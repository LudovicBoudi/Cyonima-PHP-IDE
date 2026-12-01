<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Calcul d'aimantation intelligente pour le concepteur d'interface.
 *
 * On compare les bords et centres du contrôle déplacé à ceux des autres
 * contrôles, aux marges et au centre du canevas, ainsi qu'aux espacements
 * réguliers déjà présents. Le candidat le plus proche gagne, à condition d'être
 * dans le seuil. Les lignes retournées sont les coordonnées des guides à
 * afficher.
 */
final class AlignmentGuides
{
    public const THRESHOLD = 6;

    public const MARGIN = 16;

    /**
     * @param array{x: int, y: int, width: int, height: int} $moving
     * @param list<array{x: int, y: int, width: int, height: int}> $others
     * @param null|array{width: int, height: int} $bounds
     * @param array{margins?: bool, centers?: bool, alignments?: bool, spacing?: bool} $filters
     * @return array{
     *     x: int,
     *     y: int,
     *     vertical: list<int>,
     *     horizontal: list<int>,
     *     margins: array{vertical: list<int>, horizontal: list<int>},
     *     centers: array{vertical: null|int, horizontal: null|int},
     *     spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>,
     *     distances: list<array{
     *         axis: 'x'|'y', start: int, end: int, gap: int, cross: int,
     *         kind: 'margin'|'nearest'
     *     }>,
     *     aligned: bool
     * }
     */
    public static function align(
        array $moving,
        array $others,
        int $threshold = self::THRESHOLD,
        ?array $bounds = null,
        int $margin = self::MARGIN,
        array $filters = [],
    ): array {
        $threshold = max(0, $threshold);
        $margin = max(0, $margin);
        $filters = [
            'margins' => (bool) ($filters['margins'] ?? true),
            'centers' => (bool) ($filters['centers'] ?? true),
            'alignments' => (bool) ($filters['alignments'] ?? true),
            'spacing' => (bool) ($filters['spacing'] ?? true),
        ];
        $x = $moving['x'];
        $y = $moving['y'];
        $vertical = [];
        $horizontal = [];
        $margins = ['vertical' => [], 'horizontal' => []];
        $centers = ['vertical' => null, 'horizontal' => null];
        $spacing = [];

        /** @var list<array{position: int, guide: int, kind: string, spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>}> $candidatesX */
        $candidatesX = [];
        /** @var list<array{position: int, guide: int, kind: string, spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>}> $candidatesY */
        $candidatesY = [];

        if ($filters['margins'] && $bounds !== null && $margin > 0
            && $bounds['width'] > 0 && $bounds['height'] > 0) {
            $left = max(0, min($margin, $bounds['width']));
            $right = max(0, min($bounds['width'], $bounds['width'] - $margin));
            $top = max(0, min($margin, $bounds['height']));
            $bottom = max(0, min($bounds['height'], $bounds['height'] - $margin));

            $margins['vertical'] = $left === $right ? [$left] : [$left, $right];
            $margins['horizontal'] = $top === $bottom ? [$top] : [$top, $bottom];

            $candidatesX[] = self::candidate($left, $left, 'margin');
            $candidatesX[] = self::candidate(
                $bounds['width'] - $margin - $moving['width'],
                $right,
                'margin',
            );
            $candidatesY[] = self::candidate($top, $top, 'margin');
            $candidatesY[] = self::candidate(
                $bounds['height'] - $margin - $moving['height'],
                $bottom,
                'margin',
            );
        }

        if ($filters['centers'] && $bounds !== null && $bounds['width'] > 0 && $bounds['height'] > 0) {
            $centers['vertical'] = (int) round($bounds['width'] / 2);
            $centers['horizontal'] = (int) round($bounds['height'] / 2);

            $candidatesX[] = self::candidate(
                (int) round(($bounds['width'] - $moving['width']) / 2),
                $centers['vertical'],
                'center',
            );
            $candidatesY[] = self::candidate(
                (int) round(($bounds['height'] - $moving['height']) / 2),
                $centers['horizontal'],
                'center',
            );
        }

        if ($filters['alignments']) {
            foreach ($others as $other) {
                $candidatesX[] = self::candidate($other['x'], $other['x'], 'edge');
                $candidatesX[] = self::candidate(
                    $other['x'] + $other['width'] - $moving['width'],
                    $other['x'] + $other['width'],
                    'edge',
                );
                $candidatesX[] = self::candidate(
                    (int) round($other['x'] + ($other['width'] - $moving['width']) / 2),
                    (int) round($other['x'] + $other['width'] / 2),
                    'edge',
                );

                $candidatesY[] = self::candidate($other['y'], $other['y'], 'edge');
                $candidatesY[] = self::candidate(
                    $other['y'] + $other['height'] - $moving['height'],
                    $other['y'] + $other['height'],
                    'edge',
                );
                $candidatesY[] = self::candidate(
                    (int) round($other['y'] + ($other['height'] - $moving['height']) / 2),
                    (int) round($other['y'] + $other['height'] / 2),
                    'edge',
                );
            }
        }

        if ($filters['spacing']) {
            foreach (self::spacingCandidates($moving, $others, 'x') as $candidate) {
                $candidatesX[] = $candidate;
            }
            foreach (self::spacingCandidates($moving, $others, 'y') as $candidate) {
                $candidatesY[] = $candidate;
            }
        }

        if ($bounds !== null) {
            $maxX = max(0, $bounds['width'] - $moving['width']);
            $maxY = max(0, $bounds['height'] - $moving['height']);
            $candidatesX = array_values(array_filter(
                $candidatesX,
                static fn (array $candidate): bool => $candidate['position'] >= 0
                    && $candidate['position'] <= $maxX,
            ));
            $candidatesY = array_values(array_filter(
                $candidatesY,
                static fn (array $candidate): bool => $candidate['position'] >= 0
                    && $candidate['position'] <= $maxY,
            ));
        }

        $bestX = self::closest($candidatesX, $moving['x'], $threshold);
        $bestY = self::closest($candidatesY, $moving['y'], $threshold);

        if ($bestX !== null) {
            $x = $bestX['position'];
            $vertical[] = $bestX['guide'];
            foreach ($bestX['spacing'] as $segment) {
                $spacing[] = $segment;
            }
        }
        if ($bestY !== null) {
            $y = $bestY['position'];
            $horizontal[] = $bestY['guide'];
            foreach ($bestY['spacing'] as $segment) {
                $spacing[] = $segment;
            }
        }

        $vertical = array_values(array_unique($vertical));
        $horizontal = array_values(array_unique($horizontal));
        $spacing = self::uniqueSpacing($spacing);
        $distances = self::distanceSegments(
            $x,
            $y,
            $moving,
            $others,
            $bounds,
            $filters['margins'] ? $margin : 0,
        );

        return [
            'x' => $x,
            'y' => $y,
            'vertical' => $vertical,
            'horizontal' => $horizontal,
            'margins' => $margins,
            'centers' => $centers,
            'spacing' => $spacing,
            'distances' => $distances,
            'aligned' => $bestX !== null || $bestY !== null,
        ];
    }

    /**
     * @return array{
     *     position: int,
     *     guide: int,
     *     kind: string,
     *     spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>
     * }
     */
    private static function candidate(int $position, int $guide, string $kind, array $spacing = []): array
    {
        return [
            'position' => $position,
            'guide' => $guide,
            'kind' => $kind,
            'spacing' => $spacing,
        ];
    }

    /**
     * @param list<array{position: int, guide: int, kind: string, spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>}> $candidates
     * @return null|array{position: int, guide: int, kind: string, spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>}
     */
    private static function closest(array $candidates, int $position, int $threshold): ?array
    {
        $best = null;
        $bestDistance = $threshold + 1;

        foreach ($candidates as $candidate) {
            $distance = abs($candidate['position'] - $position);
            if ($distance <= $threshold && $distance < $bestDistance) {
                $best = $candidate;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * Détecte les espacements identiques entre deux contrôles déjà placés.
     *
     * @param array{x: int, y: int, width: int, height: int} $moving
     * @param list<array{x: int, y: int, width: int, height: int}> $others
     * @return list<array{position: int, guide: int, kind: string, spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>}>
     */
    private static function spacingCandidates(array $moving, array $others, string $axis): array
    {
        $size = $axis === 'x' ? 'width' : 'height';
        $crossStart = $axis === 'x' ? 'y' : 'x';
        $crossSize = $axis === 'x' ? 'height' : 'width';
        $candidates = [];
        $count = count($others);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $others[$i];
                $b = $others[$j];

                $overlap = min(
                    $a[$crossStart] + $a[$crossSize],
                    $b[$crossStart] + $b[$crossSize],
                ) > max($a[$crossStart], $b[$crossStart]);

                if (!$overlap) {
                    continue;
                }

                $left = $a[$axis] <= $b[$axis] ? $a : $b;
                $right = $left === $a ? $b : $a;
                $gap = $right[$axis] - ($left[$axis] + $left[$size]);

                if ($gap <= 0) {
                    continue;
                }

                $cross = (int) round((
                    max($a[$crossStart], $b[$crossStart])
                    + min($a[$crossStart] + $a[$crossSize], $b[$crossStart] + $b[$crossSize])
                ) / 2);

                $start = $right[$axis] + $right[$size];
                $position = $start + $gap;
                $candidates[] = self::candidate($position, $position, 'spacing', [
                    [
                        'axis' => $axis,
                        'start' => $start,
                        'end' => $position,
                        'gap' => $gap,
                        'cross' => $cross,
                    ],
                ]);

                $end = $left[$axis];
                $position = $end - $gap - $moving[$size];
                $candidates[] = self::candidate($position, $position, 'spacing', [
                    [
                        'axis' => $axis,
                        'start' => $position + $moving[$size],
                        'end' => $end,
                        'gap' => $gap,
                        'cross' => $cross,
                    ],
                ]);

                if ($gap < $moving[$size]) {
                    continue;
                }

                $start = $left[$axis] + $left[$size];
                $position = $start + intdiv($gap - $moving[$size], 2);
                $segments = [];
                $leftGap = $position - $start;
                $rightGap = $right[$axis] - ($position + $moving[$size]);

                if ($leftGap > 0) {
                    $segments[] = [
                        'axis' => $axis,
                        'start' => $start,
                        'end' => $position,
                        'gap' => $leftGap,
                        'cross' => $cross,
                    ];
                }
                if ($rightGap > 0) {
                    $segments[] = [
                        'axis' => $axis,
                        'start' => $position + $moving[$size],
                        'end' => $right[$axis],
                        'gap' => $rightGap,
                        'cross' => $cross,
                    ];
                }

                if ($segments !== []) {
                    $candidates[] = self::candidate($position, $position, 'spacing', $segments);
                }
            }
        }

        return $candidates;
    }

    /**
     * Cotes des bords du canevas et du voisin le plus proche.
     *
     * @param array{x: int, y: int, width: int, height: int} $moving
     * @param list<array{x: int, y: int, width: int, height: int}> $others
     * @param null|array{width: int, height: int} $bounds
     * @return list<array{
     *     axis: 'x'|'y', start: int, end: int, gap: int, cross: int,
     *     kind: 'margin'|'nearest'
     * }>
     */
    private static function distanceSegments(
        int $x,
        int $y,
        array $moving,
        array $others,
        ?array $bounds,
        int $margin,
    ): array {
        $width = $moving['width'];
        $height = $moving['height'];
        $centerX = $x + intdiv($width, 2);
        $centerY = $y + intdiv($height, 2);
        $segments = [];

        if ($bounds !== null && $margin > 0) {
            if ($x > 0) {
                $segments[] = [
                    'axis' => 'x',
                    'start' => 0,
                    'end' => $x,
                    'gap' => $x,
                    'cross' => $centerY,
                    'kind' => 'margin',
                ];
            }

            $right = max(0, $bounds['width'] - ($x + $width));
            if ($right > 0) {
                $segments[] = [
                    'axis' => 'x',
                    'start' => $x + $width,
                    'end' => $bounds['width'],
                    'gap' => $right,
                    'cross' => $centerY,
                    'kind' => 'margin',
                ];
            }

            if ($y > 0) {
                $segments[] = [
                    'axis' => 'y',
                    'start' => 0,
                    'end' => $y,
                    'gap' => $y,
                    'cross' => $centerX,
                    'kind' => 'margin',
                ];
            }

            $bottom = max(0, $bounds['height'] - ($y + $height));
            if ($bottom > 0) {
                $segments[] = [
                    'axis' => 'y',
                    'start' => $y + $height,
                    'end' => $bounds['height'],
                    'gap' => $bottom,
                    'cross' => $centerX,
                    'kind' => 'margin',
                ];
            }
        }

        $nearest = null;
        $nearestGap = PHP_INT_MAX;

        foreach ($others as $other) {
            $overlapY = min($y + $height, $other['y'] + $other['height']) > max($y, $other['y']);
            $overlapX = min($x + $width, $other['x'] + $other['width']) > max($x, $other['x']);
            $crossY = (int) round((
                max($y, $other['y'])
                + min($y + $height, $other['y'] + $other['height'])
            ) / 2);
            $crossX = (int) round((
                max($x, $other['x'])
                + min($x + $width, $other['x'] + $other['width'])
            ) / 2);
            $candidates = [];

            if ($overlapY) {
                $gap = $x - ($other['x'] + $other['width']);
                if ($gap > 0) {
                    $candidates[] = [
                        'axis' => 'x',
                        'start' => $other['x'] + $other['width'],
                        'end' => $x,
                        'gap' => $gap,
                        'cross' => $crossY,
                        'kind' => 'nearest',
                    ];
                }

                $gap = $other['x'] - ($x + $width);
                if ($gap > 0) {
                    $candidates[] = [
                        'axis' => 'x',
                        'start' => $x + $width,
                        'end' => $other['x'],
                        'gap' => $gap,
                        'cross' => $crossY,
                        'kind' => 'nearest',
                    ];
                }
            }

            if ($overlapX) {
                $gap = $y - ($other['y'] + $other['height']);
                if ($gap > 0) {
                    $candidates[] = [
                        'axis' => 'y',
                        'start' => $other['y'] + $other['height'],
                        'end' => $y,
                        'gap' => $gap,
                        'cross' => $crossX,
                        'kind' => 'nearest',
                    ];
                }

                $gap = $other['y'] - ($y + $height);
                if ($gap > 0) {
                    $candidates[] = [
                        'axis' => 'y',
                        'start' => $y + $height,
                        'end' => $other['y'],
                        'gap' => $gap,
                        'cross' => $crossX,
                        'kind' => 'nearest',
                    ];
                }
            }

            foreach ($candidates as $candidate) {
                if ($candidate['gap'] < $nearestGap) {
                    $nearest = $candidate;
                    $nearestGap = $candidate['gap'];
                }
            }
        }

        if ($nearest !== null) {
            $segments[] = $nearest;
        }

        return $segments;
    }

    /**
     * @param list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}> $spacing
     * @return list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>
     */
    private static function uniqueSpacing(array $spacing): array
    {
        $unique = [];
        foreach ($spacing as $segment) {
            $key = $segment['axis'] . ':' . $segment['start'] . ':' . $segment['end'];
            $unique[$key] = $segment;
        }

        return array_values($unique);
    }
}
