<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

use Cyonima\Runtime\SceneDocument;

/**
 * Génère du code PHP 2D natif depuis un document de scène.
 *
 * Le fichier produit est un point de départ exécutable : il utilise
 * `Cyonima\Game` et peut être compilé en binaire GTK par le compilateur natif.
 * La scène JSON reste la source de vérité ; le PHP généré peut être enrichi
 * manuellement (logique, entrées, collisions).
 */
final class SceneCompiler
{
    public function __construct(private readonly string $projectRoot)
    {
    }

    /** @return array{ok: bool, message: string, path: string, source: string} */
    public function compile(SceneDocument $scene, ?string $output = null): array
    {
        $project = rtrim($this->projectRoot, '/');
        $slug = SceneDocument::slug($scene->name());
        $path = $output !== null && $output !== ''
            ? $output
            : $project . '/scenes/' . $slug . '.php';

        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new CompilerException('Dossier impossible à créer : ' . $directory);
        }

        $source = $this->generate($scene);

        if (file_put_contents($path, $source) === false) {
            throw new CompilerException('Écriture impossible : ' . $path);
        }

        return [
            'ok' => true,
            'message' => 'Scène exportée : ' . $path,
            'path' => $path,
            'source' => $source,
        ];
    }

    public function generate(SceneDocument $scene): string
    {
        $slug = SceneDocument::slug($scene->name());
        $appId = 'com.cyonima.scene.' . str_replace('-', '.', $slug);
        $title = addslashes($scene->name());
        $background = $this->color($scene->background());
        $textures = [];
        $tilemaps = 0;
        $captures = [];
        $prologue = '';
        $draw = '';

        foreach ($scene->entities() as $entity) {
            if (($entity['visible'] ?? true) === false) {
                continue;
            }

            $type = (string) $entity['type'];
            $entityOpacity = max(0.0, min(1.0, (float) ($entity['opacity'] ?? 1.0)));
            $name = (string) $entity['name'];
            $x = (float) $entity['x'];
            $y = (float) $entity['y'];
            $width = (float) $entity['width'];
            $height = (float) $entity['height'];
            $color = $this->color((string) $entity['color'], $entityOpacity);

            if ($type === 'sprite') {
                $texture = (string) $entity['texture'];

                if ($texture !== '') {
                    if (!isset($textures[$texture])) {
                        $variable = 'texture' . (count($textures) + 1);
                        $textures[$texture] = $variable;
                        $captures[] = '$' . $variable;
                        $prologue .= '$' . $variable . ' = new Texture('
                            . var_export($texture, true) . ");\n";
                    }

                    $draw .= '    // ' . $this->comment($name) . "\n";
                    if ($entityOpacity >= 0.999) {
                        $draw .= '    $canvas->image('
                            . var_export($texture, true)
                            . ', ' . $this->number($x)
                            . ', ' . $this->number($y)
                            . ', ' . $this->number($width)
                            . ', ' . $this->number($height) . ");\n";
                    } else {
                        $draw .= '    $canvas->imagePartAlpha('
                            . var_export($texture, true)
                            . ', 0.0, 0.0, '
                            . 'floatval(game_image_width(' . var_export($texture, true) . ')), '
                            . 'floatval(game_image_height(' . var_export($texture, true) . ')), '
                            . $this->number($x) . ', ' . $this->number($y)
                            . ', ' . $this->number($width)
                            . ', ' . $this->number($height)
                            . ', ' . $this->number($entityOpacity) . ");\n";
                    }
                } else {
                    $draw .= '    // ' . $this->comment($name) . "\n";
                    $draw .= '    $canvas->rect('
                        . $this->number($x) . ', ' . $this->number($y)
                        . ', ' . $this->number($width) . ', ' . $this->number($height)
                        . ', ' . $color . ", true);\n";
                }

                continue;
            }

            if ($type === 'rect') {
                $draw .= '    // ' . $this->comment($name) . "\n";
                $draw .= '    $canvas->rect('
                    . $this->number($x) . ', ' . $this->number($y)
                    . ', ' . $this->number($width) . ', ' . $this->number($height)
                    . ', ' . $color . ", true);\n";

                continue;
            }

            if ($type === 'text') {
                $draw .= '    // ' . $this->comment($name) . "\n";
                $draw .= '    $canvas->text('
                    . var_export((string) $entity['text'], true) . ', '
                    . $this->number($x) . ', ' . $this->number($y + (float) $entity['fontSize'])
                    . ', ' . $this->number((float) $entity['fontSize'])
                    . ', ' . $color . ");\n";

                continue;
            }

            if ($type === 'tilemap') {
                $texture = (string) $entity['texture'];

                if ($texture === '') {
                    continue;
                }

                if (!isset($textures[$texture])) {
                    $variable = 'texture' . (count($textures) + 1);
                    $textures[$texture] = $variable;
                    $captures[] = '$' . $variable;
                    $prologue .= '$' . $variable . ' = new Texture('
                        . var_export($texture, true) . ");\n";
                }

                $layers = (array) ($entity['layers'] ?? [[
                    'name' => 'Calque 1',
                    'rows' => $entity['tiles'],
                    'visible' => true,
                ]]);

                foreach ($layers as $layer) {
                    if (($layer['visible'] ?? true) === false) {
                        continue;
                    }

                    $tilemaps++;
                    $tilemap = 'tilemap' . $tilemaps;
                    $rows = array_map(
                        static fn (string $row): string => var_export($row, true),
                        (array) $layer['rows'],
                    );
                    $captures[] = '$' . $tilemap;
                    $prologue .= '$' . $tilemap . ' = Tilemap::fromRows(['
                        . implode(', ', $rows) . '], '
                        . (int) $entity['tileSize'] . ', '
                        . (int) $entity['tileSize'] . ");\n";

                    $draw .= '    // ' . $this->comment(
                        $name . ' / ' . (string) ($layer['name'] ?? 'Calque'),
                    ) . "\n";
                    $draw .= '    $canvas->push();' . "\n";
                    $draw .= '    $canvas->translate('
                        . $this->number($x) . ', ' . $this->number($y) . ");\n";
                    $draw .= '    $' . $tilemap . '->drawWithOpacity($canvas, $'
                        . $textures[$texture] . ', '
                        . (int) $entity['tileColumns'] . ', 1.0, '
                        . $this->number(
                            $entityOpacity * (float) ($layer['opacity'] ?? 1.0),
                        )
                        . ");\n";
                    $draw .= '    $canvas->pop();' . "\n";
                }
            }
        }

        $uses = "use Cyonima\\Game\\Canvas;\n"
            . "use Cyonima\\Game\\Color;\n"
            . "use Cyonima\\Game\\Game;\n"
            . "use Cyonima\\Game\\Texture;\n"
            . "use Cyonima\\Game\\Tilemap;\n";

        $prologueBlock = $prologue !== '' ? "\n" . $prologue : '';
        $captureClause = $captures !== []
            ? ' use (' . implode(', ', $captures) . ')'
            : '';

        return <<<PHP
            <?php

            declare(strict_types=1);

            /*
             * Scène native générée par Cyonima IDE.
             * Modèle : scenes/{$slug}.scene.json
             *
             * Fichier de départ : ajoutez la logique (entrées, collisions,
             * animations) puis compilez avec bin/cyonima-compile.
             */

            {$uses}
            \$game = new Game(
                '{$appId}',
                '{$title}',
                {$scene->width()},
                {$scene->height()}
            );
            {$prologueBlock}
            \$game->onDraw(function (Canvas \$canvas){$captureClause}: void {
                \$canvas->clear({$background});
            {$draw}
            });

            \$game->run();

            PHP;
    }

    private function color(string $hex, float $alpha = 1.0): string
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0]
                . $hex[1] . $hex[1]
                . $hex[2] . $hex[2];
        }

        $r = hexdec(substr($hex, 0, 2)) / 255.0;
        $g = hexdec(substr($hex, 2, 2)) / 255.0;
        $b = hexdec(substr($hex, 4, 2)) / 255.0;

        return 'new Color('
            . $this->number($r) . ', '
            . $this->number($g) . ', '
            . $this->number($b) . ', ' . $this->number($alpha) . ')';
    }

    private function number(float $value): string
    {
        $text = number_format($value, 6, '.', '');

        $text = rtrim(rtrim($text, '0'), '.');

        if ($text === '') {
            $text = '0';
        }

        return str_contains($text, '.') ? $text : $text . '.0';
    }

    private function comment(string $name): string
    {
        return str_replace(["\r", "\n", '*/'], ' ', $name);
    }
}
