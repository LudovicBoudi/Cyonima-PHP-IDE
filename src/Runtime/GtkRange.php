<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/** Pont minimal vers GtkScale / GtkRange. */
final class GtkRange
{
    private static ?FFI $ffi = null;

    private const CDEF = <<<'C'
        void  *gtk_scale_new_with_range(int orientation, double min, double max, double step);
        void   gtk_range_set_value(void *range, double value);
        double gtk_range_get_value(void *range);
        void   gtk_range_set_range(void *range, double min, double max);
        void   gtk_scale_set_draw_value(void *scale, int draw_value);
        void   gtk_scale_set_digits(void *scale, int digits);
        void   gtk_scale_set_value_pos(void *scale, int position);
        void   gtk_scale_add_mark(void *scale, double value, int position, const char *markup);
        void   gtk_scale_clear_marks(void *scale);
        C;

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtk-4.so.1');
    }

    public static function newScale(
        int $orientation,
        float $minimum,
        float $maximum,
        float $step,
    ): CData {
        return self::ffi()->gtk_scale_new_with_range(
            $orientation,
            $minimum,
            $maximum,
            $step,
        );
    }

    public static function setValue(CData $range, float $value): void
    {
        self::ffi()->gtk_range_set_value($range, $value);
    }

    public static function value(CData $range): float
    {
        return (float) self::ffi()->gtk_range_get_value($range);
    }

    public static function setRange(CData $range, float $minimum, float $maximum): void
    {
        self::ffi()->gtk_range_set_range($range, $minimum, $maximum);
    }

    public static function setDrawValue(CData $scale, bool $draw): void
    {
        self::ffi()->gtk_scale_set_draw_value($scale, $draw ? 1 : 0);
    }

    public static function setDigits(CData $scale, int $digits): void
    {
        self::ffi()->gtk_scale_set_digits($scale, $digits);
    }

    public static function setValuePosition(CData $scale, int $position): void
    {
        self::ffi()->gtk_scale_set_value_pos($scale, $position);
    }

    public static function addMark(
        CData $scale,
        float $value,
        int $position,
        ?string $markup = null,
    ): void {
        self::ffi()->gtk_scale_add_mark($scale, $value, $position, $markup);
    }

    public static function clearMarks(CData $scale): void
    {
        self::ffi()->gtk_scale_clear_marks($scale);
    }
}
