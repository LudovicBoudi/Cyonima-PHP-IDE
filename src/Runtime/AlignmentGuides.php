<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Calcul d'aimantation intelligente pour le concepteur d'interface.
 *
 * On compare les bords et centres du contrôle déplacé à ceux des autres
 * contrôles. Le candidat le plus proche gagne, à condition d'être dans le
 * seuil. Les lignes retournées sont les coordonnées des guides à afficher.
 */
final class AlignmentGuides
{
    public const THRESHOLD = 6;

    /**
     * @param array{x: int, y: int, width: int, height: int} $moving
     * @param list<array{x: int, y: int, width: int, height: int}> $others
     * @return array{
     *     x: int, y: int, vertical: list<int>, horizontal: list<int>, aligned: bool
     * }
     */
    public static function align(
        array $moving,
        array $others,
        int $threshold = self::THRESHOLD,
    ): array {
        $threshold = max(0, $threshold);
        $x = $moving['x'];
        $y = $moving['y'];
        $vertical = [];
        $horizontal = [];

        $bestX = null;
        $distanceX = $threshold + 1;
        $bestY = null;
        $distanceY = $threshold + 1;

        foreach ($others as $other) {
            $candidatesX = [
                ['position' => $other['x'], 'guide' => $other['x']],
                ['position' => $other['x'] + $other['width'] - $moving['width'], 'guide' => $other['x'] + $other['width']],
                ['position' => (int) round($other['x'] + ($other['width'] - $moving['width']) / 2), 'guide' => (int) round($other['x'] + $other['width'] / 2)],
            ];

            foreach ($candidatesX as $candidate) {
                $distance = abs($candidate['position'] - $moving['x']);
                if ($distance <= $threshold && $distance < $distanceX) {
                    $bestX = $candidate;
                    $distanceX = $distance;
                }
            }

            $candidatesY = [
                ['position' => $other['y'], 'guide' => $other['y']],
                ['position' => $other['y'] + $other['height'] - $moving['height'], 'guide' => $other['y'] + $other['height']],
                ['position' => (int) round($other['y'] + ($other['height'] - $moving['height']) / 2), 'guide' => (int) round($other['y'] + $other['height'] / 2)],
            ];

            foreach ($candidatesY as $candidate) {
                $distance = abs($candidate['position'] - $moving['y']);
                if ($distance <= $threshold && $distance < $distanceY) {
                    $bestY = $candidate;
                    $distanceY = $distance;
                }
            }
        }

        if ($bestX !== null) {
            $x = (int) $bestX['position'];
            $vertical[] = (int) $bestX['guide'];
        }
        if ($bestY !== null) {
            $y = (int) $bestY['position'];
            $horizontal[] = (int) $bestY['guide'];
        }

        $vertical = array_values(array_unique($vertical));
        $horizontal = array_values(array_unique($horizontal));

        return [
            'x' => $x,
            'y' => $y,
            'vertical' => $vertical,
            'horizontal' => $horizontal,
            'aligned' => $bestX !== null || $bestY !== null,
        ];
    }
}
