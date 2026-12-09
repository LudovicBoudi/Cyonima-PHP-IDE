<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Analyse des types callable typés : `callable(int,array<string,int>):array<int>`.
 *
 * Les paramètres peuvent contenir des génériques avec des virgules ; le
 * découpage se fait uniquement au niveau supérieur.
 */
final class CallableType
{
    public static function is(string $type): bool
    {
        return $type === 'callable' || self::parse($type) !== null;
    }

    /** @return null|array{params: list<string>, return: string} */
    public static function parse(string $type): ?array
    {
        if (!str_starts_with($type, 'callable(')) {
            return null;
        }

        $close = strpos($type, ')', 9);

        if ($close === false || substr($type, $close + 1, 1) !== ':') {
            return null;
        }

        $paramsText = substr($type, 9, $close - 9);
        $return = substr($type, $close + 2);

        if ($return === '') {
            return null;
        }

        $params = [];

        if ($paramsText !== '') {
            $depth = 0;
            $start = 0;
            $length = strlen($paramsText);

            for ($index = 0; $index <= $length; $index++) {
                $char = $index < $length ? $paramsText[$index] : ',';

                if ($char === '<' || $char === '(') {
                    $depth++;
                    continue;
                }

                if ($char === '>' || $char === ')') {
                    $depth--;
                    continue;
                }

                if ($char === ',' && $depth === 0) {
                    $param = trim(substr($paramsText, $start, $index - $start));

                    if ($param === '') {
                        return null;
                    }

                    $params[] = $param;
                    $start = $index + 1;
                }
            }
        }

        return ['params' => $params, 'return' => $return];
    }
}
