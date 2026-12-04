<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;

/**
 * Aperçu miniature d'un formulaire dans la palette.
 *
 * Les contrôles sont dessinés comme de petits rectangles colorés, à l'échelle
 * du canevas. Aucun widget réel du formulaire n'est instancié.
 */
final class FormThumbnail
{
    /**
     * @param array<string, mixed> $form
     */
    public static function render(array $form, int $width = 44, int $height = 30): Fixed
    {
        $thumbnail = (new Fixed($width, $height))->cssClass('form-thumbnail');

        foreach (self::layout($form, $width, $height) as $control) {
            $part = (new Box(Orientation::VERTICAL, 0))
                ->cssClass('form-thumbnail-control type-' . $control['type'])
                ->canTarget(false)
                ->sizeRequest($control['width'], $control['height']);
            $thumbnail->put($part, $control['x'], $control['y']);
        }

        return $thumbnail;
    }

    /**
     * @param array<string, mixed> $form
     * @return list<array{type: string, x: int, y: int, width: int, height: int}>
     */
    public static function layout(array $form, int $width, int $height): array
    {
        $width = max(1, $width);
        $height = max(1, $height);
        $sourceWidth = max(1, (int) ($form['width'] ?? 720));
        $sourceHeight = max(1, (int) ($form['height'] ?? 480));
        $scale = min($width / $sourceWidth, $height / $sourceHeight);
        $offsetX = ($width - $sourceWidth * $scale) / 2;
        $offsetY = ($height - $sourceHeight * $scale) / 2;
        $controls = [];

        foreach (($form['widgets'] ?? []) as $widget) {
            if (!is_array($widget) || !is_string($widget['type'] ?? null)) {
                continue;
            }

            $type = strtolower((string) preg_replace('/[^a-z0-9-]+/i', '', $widget['type']));
            $x = (int) round($offsetX + (int) ($widget['x'] ?? 0) * $scale);
            $y = (int) round($offsetY + (int) ($widget['y'] ?? 0) * $scale);
            $w = max(1, (int) round((int) ($widget['width'] ?? 80) * $scale));
            $h = max(1, (int) round((int) ($widget['height'] ?? 24) * $scale));
            $x = max(0, min($width - 1, $x));
            $y = max(0, min($height - 1, $y));

            $controls[] = [
                'type' => $type === '' ? 'label' : $type,
                'x' => $x,
                'y' => $y,
                'width' => max(1, min($width - $x, $w)),
                'height' => max(1, min($height - $y, $h)),
            ];
        }

        return $controls;
    }
}
