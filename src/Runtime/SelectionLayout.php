<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Alignement et répartition d’une multi-sélection du concepteur.
 *
 * Les calculs sont purs (sans GTK) pour être testables : les entrées portent
 * des coordonnées entières et les sorties ne contiennent que des positions.
 */
final class SelectionLayout
{
    public const MODES = [
        'left',
        'center-h',
        'right',
        'top',
        'center-v',
        'bottom',
        'distribute-h',
        'distribute-v',
    ];

    /**
     * @param list<array{id: string, x: int, y: int, width: int, height: int}> $items
     * @return array<string, array{x: int, y: int}>
     */
    public static function align(array $items, string $mode): array
    {
        if (count($items) < 2 || !in_array($mode, self::MODES, true)) {
            return [];
        }

        $left = min(array_map(static fn (array $item): int => $item['x'], $items));
        $right = max(array_map(
            static fn (array $item): int => $item['x'] + $item['width'],
            $items,
        ));
        $top = min(array_map(static fn (array $item): int => $item['y'], $items));
        $bottom = max(array_map(
            static fn (array $item): int => $item['y'] + $item['height'],
            $items,
        ));

        /** @var array<string, array{x: int, y: int}> $positions */
        $positions = [];

        if ($mode === 'distribute-h') {
            return self::distribute($items, 'x');
        }

        if ($mode === 'distribute-v') {
            return self::distribute($items, 'y');
        }

        foreach ($items as $item) {
            $x = $item['x'];
            $y = $item['y'];

            $x = match ($mode) {
                'left' => $left,
                'right' => $right - $item['width'],
                'center-h' => (int) round(($left + $right) / 2 - $item['width'] / 2),
                default => $x,
            };

            $y = match ($mode) {
                'top' => $top,
                'bottom' => $bottom - $item['height'],
                'center-v' => (int) round(($top + $bottom) / 2 - $item['height'] / 2),
                default => $y,
            };

            $positions[$item['id']] = [
                'x' => max(0, $x),
                'y' => max(0, $y),
            ];
        }

        return $positions;
    }

    /**
     * @param list<array{id: string, x: int, y: int, width: int, height: int}> $items
     * @return array<string, array{x: int, y: int}>
     */
    private static function distribute(array $items, string $axis): array
    {
        $size = $axis === 'x' ? 'width' : 'height';
        $count = count($items);

        usort($items, static function (array $left, array $right) use ($axis): int {
            return $left[$axis] <=> $right[$axis]
                ?: $left['y'] <=> $right['y']
                ?: $left['x'] <=> $right['x'];
        });

        $first = $items[0][$axis];
        $lastItem = $items[$count - 1];
        $last = $lastItem[$axis] + $lastItem[$size];
        $occupied = 0;

        foreach ($items as $item) {
            $occupied += $item[$size];
        }

        $gap = max(0.0, ($last - $first - $occupied) / max(1, $count - 1));
        $cursor = (float) $first;

        /** @var array<string, array{x: int, y: int}> $positions */
        $positions = [];

        foreach ($items as $index => $item) {
            $axisPosition = (int) round($cursor);

            if ($index === $count - 1) {
                $axisPosition = $last - $item[$size];
            }

            $positions[$item['id']] = [
                'x' => $axis === 'x' ? max(0, $axisPosition) : $item['x'],
                'y' => $axis === 'y' ? max(0, $axisPosition) : $item['y'],
            ];

            $cursor += $item[$size] + $gap;
        }

        return $positions;
    }
}
