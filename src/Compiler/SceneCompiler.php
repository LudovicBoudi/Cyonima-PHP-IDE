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
        $updates = '';
        $tweens = 0;
        $colorTweens = 0;
        $animations = 0;

        $logic = $scene->logic();
        $logicEnabled = (bool) ($logic['enabled'] ?? false);
        $playerId = '';
        $playerEntity = null;

        if ($logicEnabled && (string) ($logic['player'] ?? '') !== '') {
            $candidate = $scene->entity((string) $logic['player']);

            if ($candidate !== null && ($candidate['visible'] ?? true) !== false) {
                $playerId = (string) $candidate['id'];
                $playerEntity = $candidate;
            }
        }

        $solidVariables = [];

        if ($playerId !== '' && $playerEntity !== null) {
            $prologue .= '$playerPosition = new Vector2('
                . $this->number((float) $playerEntity['x']) . ', '
                . $this->number((float) $playerEntity['y']) . ");\n";
            $captures[] = '$playerPosition';
        }

        foreach ($scene->entities() as $entity) {
            if (($entity['visible'] ?? true) === false) {
                continue;
            }

            $type = (string) $entity['type'];
            $entityId = (string) $entity['id'];
            $entityOpacity = max(0.0, min(1.0, (float) ($entity['opacity'] ?? 1.0)));
            $name = (string) $entity['name'];
            $x = (float) $entity['x'];
            $y = (float) $entity['y'];
            $width = (float) $entity['width'];
            $height = (float) $entity['height'];

            $entityTweens = is_array($entity['tweens'] ?? null)
                ? array_values(array_filter((array) $entity['tweens'], 'is_array'))
                : [];

            if ($entityTweens === [] && is_array($entity['tween'] ?? null)) {
                $entityTweens[] = $entity['tween'];
            }

            /** @var array<string, string> $tweenVariables */
            $tweenVariables = [];

            foreach ($entityTweens as $tween) {
                $tweens++;
                $tweenVariable = '$tween' . $tweens;
                $tweenProperty = (string) $tween['property'];
                $tweenVariables[$tweenProperty] = $tweenVariable;

                if ($tweenProperty === 'color') {
                    $colorTweens++;
                    $prologue .= $tweenVariable . ' = ColorTween::between('
                        . $this->colorExpression((string) $tween['from'], '1.0')
                        . ', '
                        . $this->colorExpression((string) $tween['to'], '1.0')
                        . ', '
                        . $this->number((float) $tween['duration']) . ");\n";
                } else {
                    $factory = $tweenProperty === 'opacity'
                        ? 'Tween::opacity'
                        : 'Tween::of';
                    $prologue .= $tweenVariable . ' = ' . $factory . '('
                        . $this->number((float) $tween['from']) . ', '
                        . $this->number((float) $tween['to']) . ', '
                        . $this->number((float) $tween['duration']) . ");\n";
                }

                if ((float) $tween['delay'] > 0.0) {
                    $prologue .= $tweenVariable . '->delay('
                        . $this->number((float) $tween['delay']) . ");\n";
                }

                $prologue .= $tweenVariable . '->setEasing('
                    . var_export((string) $tween['easing'], true) . ");\n";
                $captures[] = $tweenVariable;
                $updates .= '    ' . $tweenVariable . "->update(\$delta);\n";

                if ((string) $tween['mode'] === 'yoyo') {
                    $updates .= '    if (' . $tweenVariable . "->isComplete()) {\n"
                        . '        ' . $tweenVariable . "->reverse();\n"
                        . "    }\n";
                } elseif ((string) $tween['mode'] === 'loop') {
                    $updates .= '    if (' . $tweenVariable . "->isComplete()) {\n"
                        . '        ' . $tweenVariable . "->reset();\n"
                        . "    }\n";
                }
            }

            $xExpression = isset($tweenVariables['x'])
                ? $tweenVariables['x'] . '->value()'
                : $this->number($x);
            $yExpression = isset($tweenVariables['y'])
                ? $tweenVariables['y'] . '->value()'
                : $this->number($y);
            $alphaExpression = isset($tweenVariables['opacity'])
                ? $tweenVariables['opacity'] . '->value()'
                : $this->number($entityOpacity);
            $widthExpression = isset($tweenVariables['width'])
                ? $tweenVariables['width'] . '->value()'
                : $this->number($width);
            $heightExpression = isset($tweenVariables['height'])
                ? $tweenVariables['height'] . '->value()'
                : $this->number($height);
            $fontSizeExpression = isset($tweenVariables['fontSize'])
                ? $tweenVariables['fontSize'] . '->value()'
                : $this->number((float) $entity['fontSize']);
            $color = isset($tweenVariables['color'])
                ? $tweenVariables['color'] . '->value()'
                : $this->colorExpression(
                    (string) $entity['color'],
                    $alphaExpression,
                );
            $rotationExpression = $tweenVariables['rotation'] ?? '';
            $radiusExpression = $tweenVariables['radius'] ?? '';

            if ($entityId === $playerId) {
                $xExpression = '$playerPosition->x';
                $yExpression = '$playerPosition->y';
            }

            $centerX = '(' . $xExpression . ' + (' . $widthExpression . ' / 2.0))';
            $centerY = '(' . $yExpression . ' + (' . $heightExpression . ' / 2.0))';

            if ($logicEnabled
                && ($logic['collide'] ?? true) === true
                && $playerId !== ''
                && $entityId !== $playerId
            ) {
                $solidVariables[] = '$solid' . (count($solidVariables) + 1);
                $solid = (string) end($solidVariables);
                $collision = (array) ($entity['collision'] ?? []);
                $prologue .= $solid . ' = new Rect('
                    . $this->number($x + (float) ($collision['offsetX'] ?? 0.0)) . ', '
                    . $this->number($y + (float) ($collision['offsetY'] ?? 0.0)) . ', '
                    . $this->number((float) ($collision['width'] ?? $width)) . ', '
                    . $this->number((float) ($collision['height'] ?? $height)) . ");\n";
                $captures[] = $solid;
            }

            $entityDraw = '';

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

                    $entityDraw .= '    // ' . $this->comment($name) . "\n";
                    $textureVariable = '$' . $textures[$texture];
                    $animationVariable = '';
                    $animation = (array) ($entity['animation'] ?? []);

                    if (($animation['enabled'] ?? false) === true) {
                        $animations++;
                        $animationVariable = '$animation' . $animations;
                        $fps = max(0.1, (float) ($animation['fps'] ?? 8.0));
                        $prologue .= $animationVariable . ' = new Animation('
                            . $textureVariable . ', '
                            . (int) ($animation['frameWidth'] ?? $width) . ', '
                            . (int) ($animation['frameHeight'] ?? $height) . ', '
                            . (int) ($animation['frames'] ?? 1) . ', '
                            . $this->number(1.0 / $fps) . ', '
                            . (($animation['loop'] ?? true) ? 'true' : 'false')
                            . ");\n";
                        $captures[] = $animationVariable;
                        $updates .= '    ' . $animationVariable . "->update(\$delta);\n";
                    }

                    if ($animationVariable !== '') {
                        $entityDraw .= '    ' . $animationVariable
                            . '->drawWithOpacity($canvas, '
                            . $xExpression . ', ' . $yExpression . ', '
                            . $widthExpression . ', ' . $heightExpression . ', '
                            . $alphaExpression . ");\n";
                    } elseif ($entityOpacity >= 0.999 && $tweenProperty !== 'opacity') {
                        $entityDraw .= '    $canvas->image('
                            . var_export($texture, true)
                            . ', ' . $xExpression
                            . ', ' . $yExpression
                            . ', ' . $widthExpression
                            . ', ' . $heightExpression . ");\n";
                    } else {
                        $entityDraw .= '    $canvas->imagePartAlpha('
                            . var_export($texture, true)
                            . ', 0.0, 0.0, '
                            . 'floatval(game_image_width(' . var_export($texture, true) . ')), '
                            . 'floatval(game_image_height(' . var_export($texture, true) . ')), '
                            . $xExpression . ', ' . $yExpression
                            . ', ' . $widthExpression
                            . ', ' . $heightExpression
                            . ', ' . $alphaExpression . ");\n";
                    }
                } else {
                    $entityDraw .= '    // ' . $this->comment($name) . "\n";
                    $entityDraw .= '    $canvas->rect('
                        . $xExpression . ', ' . $yExpression
                        . ', ' . $widthExpression . ', ' . $heightExpression
                        . ', ' . $color . ", true);\n";
                }
            } elseif ($type === 'rect') {
                $entityDraw .= '    // ' . $this->comment($name) . "\n";
                $entityDraw .= '    $canvas->rect('
                    . $xExpression . ', ' . $yExpression
                    . ', ' . $widthExpression . ', ' . $heightExpression
                    . ', ' . $color . ", true);\n";

            } elseif ($type === 'text') {
                $textYExpression = $tweenProperty === 'y'
                    || $tweenProperty === 'fontSize'
                    ? '(' . $yExpression . ' + ' . $fontSizeExpression . ')'
                    : $this->number($y + (float) $entity['fontSize']);
                $entityDraw .= '    // ' . $this->comment($name) . "\n";
                $entityDraw .= '    $canvas->text('
                    . var_export((string) $entity['text'], true) . ', '
                    . $xExpression . ', ' . $textYExpression
                    . ', ' . $fontSizeExpression
                    . ', ' . $color . ");\n";

            } elseif ($type === 'tilemap') {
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

                    $entityDraw .= '    // ' . $this->comment(
                        $name . ' / ' . (string) ($layer['name'] ?? 'Calque'),
                    ) . "\n";
                    $entityDraw .= '    $canvas->push();' . "\n";
                    $entityDraw .= '    $canvas->translate('
                        . $xExpression . ', ' . $yExpression . ");\n";
                    $entityDraw .= '    $' . $tilemap . '->drawWithOpacity($canvas, $'
                        . $textures[$texture] . ', '
                        . (int) $entity['tileColumns'] . ', 1.0, '
                        . '(' . $alphaExpression . ' * '
                        . $this->number((float) ($layer['opacity'] ?? 1.0)) . ')'
                        . ");\n";
                    $entityDraw .= '    $canvas->pop();' . "\n";
                }
            }

            if ($radiusExpression !== '') {
                $entityDraw .= '    // Rayon de collision' . "\n";
                $entityDraw .= '    $canvas->circle('
                    . $centerX . ', ' . $centerY . ', '
                    . $radiusExpression . '->value(), '
                    . 'new Color(1.0, 0.9, 0.2, 0.8), false);' . "\n";
            }

            if ($rotationExpression !== '') {
                $draw .= '    $canvas->push();' . "\n";
                $draw .= '    $canvas->translate('
                    . $centerX . ', ' . $centerY . ");\n";
                $draw .= '    $canvas->rotate(deg_to_rad('
                    . $rotationExpression . "->value()));\n";
                $draw .= '    $canvas->translate(-'
                    . $centerX . ', -' . $centerY . ");\n";
                $draw .= $entityDraw;
                $draw .= '    $canvas->pop();' . "\n";
            } else {
                $draw .= $entityDraw;
            }
        }

        if ($playerId !== '' && $playerEntity !== null) {
            $speed = $this->number((float) ($logic['speed'] ?? 180.0));
            $updates .= "    \$dx = 0.0;\n    \$dy = 0.0;\n";
            $updates .= '    if (Input::keyDown(\'Left\')) {' . "\n"
                . '        $dx = $dx - ' . $speed . " * \$delta;\n    }\n";
            $updates .= '    if (Input::keyDown(\'Right\')) {' . "\n"
                . '        $dx = $dx + ' . $speed . " * \$delta;\n    }\n";
            $updates .= '    if (Input::keyDown(\'Up\')) {' . "\n"
                . '        $dy = $dy - ' . $speed . " * \$delta;\n    }\n";
            $updates .= '    if (Input::keyDown(\'Down\')) {' . "\n"
                . '        $dy = $dy + ' . $speed . " * \$delta;\n    }\n";
            $updates .= "    \$previousX = \$playerPosition->x;\n";
            $updates .= "    \$playerPosition->x = \$playerPosition->x + \$dx;\n";

            if (($logic['collide'] ?? true) === true && $solidVariables !== []) {
                $collision = (array) $playerEntity['collision'];
                $playerWidth = $this->number((float) ($collision['width'] ?? $playerEntity['width']));
                $playerHeight = $this->number((float) ($collision['height'] ?? $playerEntity['height']));
                $playerOffsetX = $this->number((float) ($collision['offsetX'] ?? 0.0));
                $playerOffsetY = $this->number((float) ($collision['offsetY'] ?? 0.0));
                $updates .= '    $playerRect = new Rect('
                    . '$playerPosition->x + ' . $playerOffsetX . ', '
                    . '$playerPosition->y + ' . $playerOffsetY . ', '
                    . $playerWidth . ', ' . $playerHeight . ");\n";

                foreach ($solidVariables as $solid) {
                    $updates .= '    if (Collision::aabb($playerRect, ' . $solid . ")) {\n"
                        . "        \$playerPosition->x = \$previousX;\n    }\n";
                }
            }

            $updates .= "    \$previousY = \$playerPosition->y;\n";
            $updates .= "    \$playerPosition->y = \$playerPosition->y + \$dy;\n";

            if (($logic['collide'] ?? true) === true && $solidVariables !== []) {
                $updates .= '    $playerRect = new Rect('
                    . '$playerPosition->x + ' . $playerOffsetX . ', '
                    . '$playerPosition->y + ' . $playerOffsetY . ', '
                    . $playerWidth . ', ' . $playerHeight . ");\n";

                foreach ($solidVariables as $solid) {
                    $updates .= '    if (Collision::aabb($playerRect, ' . $solid . ")) {\n"
                        . "        \$playerPosition->y = \$previousY;\n    }\n";
                }
            }
        }

        $uses = "use Cyonima\\Game\\Canvas;\n"
            . "use Cyonima\\Game\\Color;\n"
            . "use Cyonima\\Game\\Game;\n"
            . "use Cyonima\\Game\\Texture;\n"
            . "use Cyonima\\Game\\Tilemap;\n";

        if ($tweens > 0) {
            $uses .= "use Cyonima\\Game\\Tween;\n";
        }

        if ($colorTweens > 0) {
            $uses .= "use Cyonima\\Game\\ColorTween;\n";
        }

        if ($animations > 0) {
            $uses .= "use Cyonima\\Game\\Animation;\n";
        }

        if ($playerId !== '') {
            $uses .= "use Cyonima\\Game\\Collision;\n"
                . "use Cyonima\\Game\\Input;\n"
                . "use Cyonima\\Game\\Rect;\n"
                . "use Cyonima\\Game\\Vector2;\n";
        }

        $prologueBlock = $prologue !== '' ? "\n" . $prologue : '';
        $captureClause = $captures !== []
            ? ' use (' . implode(', ', $captures) . ')'
            : '';
        $updateBlock = $updates !== ''
            ? "\n\$game->onUpdate(function (float \$delta){$captureClause}: void {\n"
                . $updates . "});\n"
            : '';

        return <<<PHP
            <?php

            declare(strict_types=1);

            /*
             * Scène native générée par Cyonima-PHP-IDE.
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
            {$prologueBlock}{$updateBlock}
            \$game->onDraw(function (Canvas \$canvas){$captureClause}: void {
                \$canvas->clear({$background});
            {$draw}
            });

            \$game->run();

            PHP;
    }

    private function color(string $hex, float $alpha = 1.0): string
    {
        return $this->colorExpression($hex, $this->number($alpha));
    }

    private function colorExpression(string $hex, string $alphaExpression): string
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
            . $this->number($b) . ', ' . $alphaExpression . ')';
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
