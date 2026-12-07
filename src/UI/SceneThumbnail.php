<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Runtime\SceneDocument;

/**
 * Miniature statique d’une scène.
 *
 * Les entités sont représentées par des rectangles colorés selon leur type.
 * Aucun widget du jeu n’est instancié : l’aperçu reste léger.
 */
final class SceneThumbnail
{
    public static function render(SceneDocument $scene, int $width = 72, int $height = 46): Fixed
    {
        $thumbnail = (new Fixed($width, $height))->cssClass('scene-thumbnail');

        foreach (self::layout($scene, $width, $height) as $entity) {
            $part = (new Box(Orientation::VERTICAL, 0))
                ->cssClass('scene-thumbnail-entity')
                ->cssClass('scene-thumbnail-' . $entity['type'])
                ->canTarget(false)
                ->sizeRequest($entity['width'], $entity['height']);
            $thumbnail->put($part, $entity['x'], $entity['y']);
        }

        return $thumbnail;
    }

    /**
     * @return list<array{type: string, x: int, y: int, width: int, height: int}>
     */
    public static function layout(SceneDocument $scene, int $width, int $height): array
    {
        $width = max(1, $width);
        $height = max(1, $height);
        $scale = min(
            $width / max(1, $scene->width()),
            $height / max(1, $scene->height()),
        );
        $offsetX = ($width - $scene->width() * $scale) / 2;
        $offsetY = ($height - $scene->height() * $scale) / 2;
        $entities = [];

        foreach ($scene->entities() as $entity) {
            $x = max(0, min($width - 1, (int) round($offsetX + (int) $entity['x'] * $scale)));
            $y = max(0, min($height - 1, (int) round($offsetY + (int) $entity['y'] * $scale)));
            $w = max(1, (int) round((int) $entity['width'] * $scale));
            $h = max(1, (int) round((int) $entity['height'] * $scale));

            $entities[] = [
                'type' => (string) $entity['type'],
                'x' => $x,
                'y' => $y,
                'width' => max(1, min($width - $x, $w)),
                'height' => max(1, min($height - $y, $h)),
            ];
        }

        return $entities;
    }
}
