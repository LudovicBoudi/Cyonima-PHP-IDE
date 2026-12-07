<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Native;

/**
 * Module mathématique scalaire : fonctions libm sans dépendance externe.
 *
 * Les noms suivent les fonctions PHP usuelles. Le binaire est déjà lié à
 * `libm` par le compilateur ; le module n’ajoute aucun drapeau de liaison.
 */
final class MathModule implements NativeModule
{
    public function name(): string
    {
        return 'math';
    }

    public function functions(): array
    {
        return [
            'pow' => new NativeFunction(
                'pow',
                ['base' => 'float', 'exponent' => 'float'],
                'float',
            ),
            'sqrt' => new NativeFunction('sqrt', ['value' => 'float'], 'float'),
            'sin' => new NativeFunction('sin', ['value' => 'float'], 'float'),
            'cos' => new NativeFunction('cos', ['value' => 'float'], 'float'),
            'tan' => new NativeFunction('tan', ['value' => 'float'], 'float'),
            'atan2' => new NativeFunction(
                'atan2',
                ['y' => 'float', 'x' => 'float'],
                'float',
            ),
            'deg_to_rad' => new NativeFunction(
                'deg_to_rad',
                ['value' => 'float'],
                'float',
            ),
            'rad_to_deg' => new NativeFunction(
                'rad_to_deg',
                ['value' => 'float'],
                'float',
            ),
            'log' => new NativeFunction('log', ['value' => 'float'], 'float'),
            'log10' => new NativeFunction('log10', ['value' => 'float'], 'float'),
            'exp' => new NativeFunction('exp', ['value' => 'float'], 'float'),
            'floor' => new NativeFunction('floor', ['value' => 'float'], 'float'),
            'ceil' => new NativeFunction('ceil', ['value' => 'float'], 'float'),
            'round' => new NativeFunction('round', ['value' => 'float'], 'float'),
            'round_to' => new NativeFunction(
                'round_to',
                ['value' => 'float', 'precision' => 'int'],
                'float',
            ),
            'fmod' => new NativeFunction(
                'fmod',
                ['left' => 'float', 'right' => 'float'],
                'float',
            ),
            'intdiv' => new NativeFunction(
                'intdiv',
                ['left' => 'int', 'right' => 'int'],
                'int',
            ),
            'fmin' => new NativeFunction(
                'fmin',
                ['left' => 'float', 'right' => 'float'],
                'float',
            ),
            'fmax' => new NativeFunction(
                'fmax',
                ['left' => 'float', 'right' => 'float'],
                'float',
            ),
            'is_nan' => new NativeFunction('is_nan', ['value' => 'float'], 'bool'),
            'math_pi' => new NativeFunction('math_pi', [], 'float'),
        ];
    }

    public function includes(): array
    {
        return ['#include <math.h>'];
    }

    public function source(): string
    {
        return <<<'C'
            static cy_float fn_pow(cy_float base, cy_float exponent)
            {
                return pow(base, exponent);
            }

            static cy_float fn_sqrt(cy_float value)
            {
                return sqrt(value);
            }

            static cy_float fn_sin(cy_float value)
            {
                return sin(value);
            }

            static cy_float fn_cos(cy_float value)
            {
                return cos(value);
            }

            static cy_float fn_tan(cy_float value)
            {
                return tan(value);
            }

            static cy_float fn_atan2(cy_float y, cy_float x)
            {
                return atan2(y, x);
            }

            static cy_float fn_deg_to_rad(cy_float value)
            {
                return value * (3.14159265358979323846 / 180.0);
            }

            static cy_float fn_rad_to_deg(cy_float value)
            {
                return value * (180.0 / 3.14159265358979323846);
            }

            static cy_float fn_log(cy_float value)
            {
                return log(value);
            }

            static cy_float fn_log10(cy_float value)
            {
                return log10(value);
            }

            static cy_float fn_exp(cy_float value)
            {
                return exp(value);
            }

            static cy_float fn_floor(cy_float value)
            {
                return floor(value);
            }

            static cy_float fn_ceil(cy_float value)
            {
                return ceil(value);
            }

            static cy_float fn_round(cy_float value)
            {
                return round(value);
            }

            static cy_float fn_round_to(cy_float value, cy_int precision)
            {
                cy_float factor = pow(10.0, (cy_float) precision);

                return round(value * factor) / factor;
            }

            static cy_float fn_fmod(cy_float left, cy_float right)
            {
                return fmod(left, right);
            }

            static cy_int fn_intdiv(cy_int left, cy_int right)
            {
                if (right == 0) {
                    fputs("cyonima: division entière par zéro\n", stderr);
                    exit(1);
                }

                return left / right;
            }

            static cy_float fn_fmin(cy_float left, cy_float right)
            {
                return fmin(left, right);
            }

            static cy_float fn_fmax(cy_float left, cy_float right)
            {
                return fmax(left, right);
            }

            static bool fn_is_nan(cy_float value)
            {
                return isnan(value) != 0;
            }

            static cy_float fn_math_pi(void)
            {
                return 3.14159265358979323846;
            }
            C;
    }

    public function pkgConfig(): ?string
    {
        return null;
    }

    public function linkFlags(): string
    {
        return '';
    }

    public function flatpakLibraries(): array
    {
        return [];
    }
}
