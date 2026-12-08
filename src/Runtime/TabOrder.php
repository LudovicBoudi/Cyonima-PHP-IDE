<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Réordonnancement des onglets de l'éditeur.
 *
 * Logique pure, testable sans GTK : déplacement d'un onglet vers un index et
 * calcul de l'index cible à partir d'une position horizontale.
 */
final class TabOrder
{
    /**
     * @param list<string> $order
     *
     * @return list<string>
     */
    public static function move(array $order, string $path, int $target): array
    {
        $index = array_search($path, $order, true);

        if ($index === false || $order === []) {
            return $order;
        }

        $target = max(0, min($target, count($order) - 1));

        if ($target === $index) {
            return $order;
        }

        array_splice($order, $index, 1);
        array_splice($order, $target, 0, [$path]);

        return array_values($order);
    }

    /**
     * @param list<string> $order
     * @param array<string, int|float> $widths
     */
    public static function targetAt(array $order, array $widths, float $position): int
    {
        if ($order === []) {
            return 0;
        }

        $cursor = 0.0;

        foreach ($order as $index => $path) {
            $width = max(1.0, (float) ($widths[$path] ?? 1.0));

            if ($position < $cursor + $width / 2.0) {
                return $index;
            }

            $cursor += $width;
        }

        return count($order) - 1;
    }
}
