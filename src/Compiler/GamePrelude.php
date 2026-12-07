<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude de jeu 2D natif : GTK4 DrawingArea + Cairo.
 *
 * La boucle est pilotée par un timer GTK à ~60 Hz ; le dessin passe par un
 * canvas Cairo valide uniquement pendant le callback de dessin.
 */
final class GamePrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Game;

        use Application;
        use RuntimeException;
        use Widget;
        use Window;

        final class Vector2
        {
            public float $x;
            public float $y;

            public function __construct(float $x, float $y)
            {
                $this->x = $x;
                $this->y = $y;
            }

            public function add(Vector2 $other): Vector2
            {
                return new Vector2($this->x + $other->x, $this->y + $other->y);
            }

            public function subtract(Vector2 $other): Vector2
            {
                return new Vector2($this->x - $other->x, $this->y - $other->y);
            }

            public function multiply(float $factor): Vector2
            {
                return new Vector2($this->x * $factor, $this->y * $factor);
            }

            public function length(): float
            {
                return sqrt(($this->x * $this->x) + ($this->y * $this->y));
            }

            public function normalized(): Vector2
            {
                $length = $this->length();

                if ($length == 0.0) {
                    return new Vector2(0.0, 0.0);
                }

                return new Vector2($this->x / $length, $this->y / $length);
            }
        }

        final class Rect
        {
            public float $x;
            public float $y;
            public float $width;
            public float $height;

            public function __construct(float $x, float $y, float $width, float $height)
            {
                $this->x = $x;
                $this->y = $y;
                $this->width = $width;
                $this->height = $height;
            }

            public function contains(float $x, float $y): bool
            {
                return $x >= $this->x
                    && $x <= $this->x + $this->width
                    && $y >= $this->y
                    && $y <= $this->y + $this->height;
            }

            public function intersects(Rect $other): bool
            {
                return $this->x < $other->x + $other->width
                    && $this->x + $this->width > $other->x
                    && $this->y < $other->y + $other->height
                    && $this->y + $this->height > $other->y;
            }

            public function right(): float
            {
                return $this->x + $this->width;
            }

            public function bottom(): float
            {
                return $this->y + $this->height;
            }

            public function center(): Vector2
            {
                return new Vector2(
                    $this->x + ($this->width / 2.0),
                    $this->y + ($this->height / 2.0)
                );
            }
        }

        final class Color
        {
            public float $r;
            public float $g;
            public float $b;
            public float $a;

            public function __construct(float $r, float $g, float $b, float $a)
            {
                $this->r = $r;
                $this->g = $g;
                $this->b = $b;
                $this->a = $a;
            }

            public static function rgb(float $r, float $g, float $b): Color
            {
                return new Color($r, $g, $b, 1.0);
            }

            public static function rgba(float $r, float $g, float $b, float $a): Color
            {
                return new Color($r, $g, $b, $a);
            }

            public static function white(): Color
            {
                return new Color(1.0, 1.0, 1.0, 1.0);
            }

            public static function black(): Color
            {
                return new Color(0.0, 0.0, 0.0, 1.0);
            }
        }

        final class Easing
        {
            private float $x1;
            private float $y1;
            private float $x2;
            private float $y2;

            public function __construct(
                float $x1,
                float $y1,
                float $x2,
                float $y2
            ) {
                if ($x1 < 0.0) {
                    $x1 = 0.0;
                }

                if ($x1 > 1.0) {
                    $x1 = 1.0;
                }

                if ($x2 < 0.0) {
                    $x2 = 0.0;
                }

                if ($x2 > 1.0) {
                    $x2 = 1.0;
                }

                $this->x1 = $x1;
                $this->y1 = $y1;
                $this->x2 = $x2;
                $this->y2 = $y2;
            }

            public static function cubicBezier(
                float $x1,
                float $y1,
                float $x2,
                float $y2
            ): Easing {
                return new Easing($x1, $y1, $x2, $y2);
            }

            public static function linear(): Easing
            {
                return new Easing(0.0, 0.0, 1.0, 1.0);
            }

            public static function ease(): Easing
            {
                return new Easing(0.25, 0.1, 0.25, 1.0);
            }

            public static function easeIn(): Easing
            {
                return new Easing(0.42, 0.0, 1.0, 1.0);
            }

            public static function easeOut(): Easing
            {
                return new Easing(0.0, 0.0, 0.58, 1.0);
            }

            public static function easeInOut(): Easing
            {
                return new Easing(0.42, 0.0, 0.58, 1.0);
            }

            public function apply(float $progress): float
            {
                if ($progress <= 0.0) {
                    return 0.0;
                }

                if ($progress >= 1.0) {
                    return 1.0;
                }

                $low = 0.0;
                $high = 1.0;
                $t = $progress;

                for ($iteration = 0; $iteration < 24; $iteration = $iteration + 1) {
                    $t = ($low + $high) / 2.0;
                    $x = $this->bezier($t, $this->x1, $this->x2);

                    if ($x < $progress) {
                        $low = $t;
                    } else {
                        $high = $t;
                    }
                }

                return $this->bezier($t, $this->y1, $this->y2);
            }

            private function bezier(float $t, float $first, float $second): float
            {
                $inverse = 1.0 - $t;

                return (3.0 * $inverse * $inverse * $t * $first)
                    + (3.0 * $inverse * $t * $t * $second)
                    + ($t * $t * $t);
            }
        }

        final class Tween
        {
            private float $from;
            private float $to;
            private float $duration;
            private float $elapsed;
            private bool $complete;
            private bool $clamp;
            private ?Tween $next;
            private ?Tween $parallel;
            private bool $paused;
            private int $repeatCount;
            private int $repeatsDone;
            private string $easing;
            private bool $easingSet;
            private ?Easing $curve;
            private bool $curveSet;
            private float $delay;
            private float $initialDelay;

            public function __construct(
                float $from,
                float $to,
                float $duration,
                bool $clamp
            ) {
                if ($duration < 0.0) {
                    $duration = 0.0;
                }

                $this->from = $from;
                $this->to = $to;
                $this->duration = $duration;
                $this->elapsed = 0.0;
                $this->complete = $duration == 0.0;
                $this->clamp = $clamp;
                $this->next = null;
                $this->parallel = null;
                $this->paused = false;
                $this->repeatCount = 0;
                $this->repeatsDone = 0;
                $this->easing = 'linear';
                $this->easingSet = false;
                $this->curve = null;
                $this->curveSet = false;
                $this->delay = 0.0;
                $this->initialDelay = 0.0;
            }

            public function setEasing(string $easing): Tween
            {
                $this->easing = $easing;
                $this->easingSet = true;

                return $this;
            }

            public function setCurve(?Easing $curve): Tween
            {
                $this->curve = $curve;
                $this->curveSet = $curve !== null;

                return $this;
            }

            public function delay(float $seconds): Tween
            {
                if ($seconds < 0.0) {
                    $seconds = 0.0;
                }

                $this->delay = $seconds;
                $this->initialDelay = $seconds;

                return $this;
            }

            public function thenEased(Tween $next, string $easing): Tween
            {
                $next->setEasing($easing);
                $this->next = $next;

                return $this;
            }

            public function withEased(Tween $parallel, string $easing): Tween
            {
                $parallel->setEasing($easing);
                $this->parallel = $parallel;

                return $parallel;
            }

            public function pause(): void
            {
                $this->paused = true;

                if ($this->parallel !== null) {
                    $this->parallel->pause();
                }

                if ($this->next !== null) {
                    $this->next->pause();
                }
            }

            public function resume(): void
            {
                $this->paused = false;

                if ($this->parallel !== null) {
                    $this->parallel->resume();
                }

                if ($this->next !== null) {
                    $this->next->resume();
                }
            }

            public function isPaused(): bool
            {
                return $this->paused;
            }

            public function repeat(int $times): Tween
            {
                if ($times < 0) {
                    $times = 0;
                }

                $this->repeatCount = $times;
                $this->repeatsDone = 0;

                return $this;
            }

            public function progress(): float
            {
                if ($this->duration <= 0.0) {
                    return 1.0;
                }

                $progress = $this->elapsed / $this->duration;

                if ($progress < 0.0) {
                    return 0.0;
                }

                if ($progress > 1.0) {
                    return 1.0;
                }

                return $progress;
            }

            public function then(Tween $next): Tween
            {
                if (!$next->easingSet) {
                    $next->setEasing($this->easing);
                }

                if (!$next->curveSet && $this->curve !== null) {
                    $next->setCurve($this->curve);
                }

                $this->next = $next;

                return $this;
            }

            public function with(Tween $parallel): Tween
            {
                if (!$parallel->easingSet) {
                    $parallel->setEasing($this->easing);
                }

                if (!$parallel->curveSet && $this->curve !== null) {
                    $parallel->setCurve($this->curve);
                }

                $this->parallel = $parallel;

                return $parallel;
            }

            public static function opacity(
                float $from,
                float $to,
                float $duration
            ): Tween {
                return new Tween($from, $to, $duration, true);
            }

            public static function of(
                float $from,
                float $to,
                float $duration
            ): Tween {
                return new Tween($from, $to, $duration, false);
            }

            public function update(float $delta): void
            {
                if ($this->paused) {
                    return;
                }

                if ($delta < 0.0) {
                    $delta = 0.0;
                }

                if ($this->delay > 0.0) {
                    if ($delta < $this->delay) {
                        $this->delay = $this->delay - $delta;

                        return;
                    }

                    $delta = $delta - $this->delay;
                    $this->delay = 0.0;
                }

                if ($this->parallel !== null) {
                    $this->parallel->update($delta);
                }

                if ($this->complete) {
                    if ($this->next !== null) {
                        $this->next->update($delta);
                        return;
                    }

                    if ($this->duration > 0.0 && $this->repeatsDone < $this->repeatCount) {
                        $this->repeatsDone = $this->repeatsDone + 1;
                        $this->elapsed = 0.0;
                        $this->complete = false;

                        if ($delta > 0.0) {
                            $this->update($delta);
                        }
                    }

                    return;
                }

                $this->elapsed = $this->elapsed + $delta;

                if ($this->elapsed >= $this->duration) {
                    $overflow = $this->elapsed - $this->duration;
                    $this->elapsed = $this->duration;
                    $this->complete = true;

                    if ($this->next !== null && $overflow > 0.0) {
                        $this->next->update($overflow);
                    } elseif ($this->next === null
                        && $this->duration > 0.0
                        && $this->repeatsDone < $this->repeatCount
                        && $overflow > 0.0
                    ) {
                        $this->repeatsDone = $this->repeatsDone + 1;
                        $this->elapsed = 0.0;
                        $this->complete = false;
                        $this->update($overflow);
                    }
                }
            }

            public function value(): float
            {
                if ($this->delay > 0.0) {
                    return $this->from;
                }

                if ($this->complete && $this->next !== null) {
                    return $this->next->value();
                }

                if ($this->duration <= 0.0) {
                    return $this->to;
                }

                $progress = $this->elapsed / $this->duration;
                $progress = $this->easeProgress($progress, $this->easing);

                return $this->normalize(
                    $this->from + (($this->to - $this->from) * $progress)
                );
            }

            public function easedValue(): float
            {
                if ($this->delay > 0.0) {
                    return $this->from;
                }

                if ($this->complete && $this->next !== null) {
                    return $this->next->easedValue();
                }

                if ($this->duration <= 0.0) {
                    return $this->to;
                }

                $progress = $this->elapsed / $this->duration;
                $progress = $progress * $progress * (3.0 - (2.0 * $progress));

                return $this->normalize(
                    $this->from + (($this->to - $this->from) * $progress)
                );
            }

            public function easeInValue(): float
            {
                if ($this->delay > 0.0) {
                    return $this->from;
                }

                if ($this->duration <= 0.0) {
                    return $this->to;
                }

                $progress = $this->elapsed / $this->duration;
                $progress = $progress * $progress;

                return $this->normalize(
                    $this->from + (($this->to - $this->from) * $progress)
                );
            }

            public function easeOutValue(): float
            {
                if ($this->delay > 0.0) {
                    return $this->from;
                }

                if ($this->duration <= 0.0) {
                    return $this->to;
                }

                $progress = $this->elapsed / $this->duration;
                $progress = 1.0 - ((1.0 - $progress) * (1.0 - $progress));

                return $this->normalize(
                    $this->from + (($this->to - $this->from) * $progress)
                );
            }

            private function easeProgress(float $progress, string $easing): float
            {
                if ($this->curve !== null) {
                    return $this->curve->apply($progress);
                }

                if ($easing === 'smooth') {
                    return $progress * $progress * (3.0 - (2.0 * $progress));
                }

                if ($easing === 'in') {
                    return $progress * $progress;
                }

                if ($easing === 'out') {
                    return 1.0 - ((1.0 - $progress) * (1.0 - $progress));
                }

                if ($easing === 'quad') {
                    return $progress * $progress;
                }

                if ($easing === 'cubic') {
                    return $progress * $progress * $progress;
                }

                if ($easing === 'quart') {
                    return $progress * $progress * $progress * $progress;
                }

                if ($easing === 'back') {
                    $back = 1.70158;
                    $shifted = $progress - 1.0;

                    return 1.0
                        + (($back + 1.0) * $shifted * $shifted * $shifted)
                        + ($back * $shifted * $shifted);
                }

                if ($easing === 'elastic' || $easing === 'elastic-out') {
                    if ($progress <= 0.0) {
                        return 0.0;
                    }

                    if ($progress >= 1.0) {
                        return 1.0;
                    }

                    $wave = (2.0 * 3.14159265358979323846) / 3.0;

                    return pow(2.0, -10.0 * $progress)
                        * sin(($progress * 10.0 - 0.75) * $wave)
                        + 1.0;
                }

                if ($easing === 'elastic-in') {
                    if ($progress <= 0.0) {
                        return 0.0;
                    }

                    if ($progress >= 1.0) {
                        return 1.0;
                    }

                    $wave = (2.0 * 3.14159265358979323846) / 3.0;

                    return -pow(2.0, (10.0 * $progress) - 10.0)
                        * sin(($progress * 10.0 - 10.75) * $wave);
                }

                if ($easing === 'bounce') {
                    $n = 7.5625;
                    $d = 2.75;

                    if ($progress < (1.0 / $d)) {
                        return $n * $progress * $progress;
                    }

                    if ($progress < (2.0 / $d)) {
                        $shifted = $progress - (1.5 / $d);

                        return ($n * $shifted * $shifted) + 0.75;
                    }

                    if ($progress < (2.5 / $d)) {
                        $shifted = $progress - (2.25 / $d);

                        return ($n * $shifted * $shifted) + 0.9375;
                    }

                    $shifted = $progress - (2.625 / $d);

                    return ($n * $shifted * $shifted) + 0.984375;
                }

                return $progress;
            }

            private function normalize(float $value): float
            {
                if (!$this->clamp) {
                    return $value;
                }

                if ($value < 0.0) {
                    return 0.0;
                }

                if ($value > 1.0) {
                    return 1.0;
                }

                return $value;
            }

            public function valueWith(string $easing): float
            {
                if ($this->delay > 0.0) {
                    return $this->from;
                }

                if ($this->duration <= 0.0) {
                    return $this->to;
                }

                $progress = $this->elapsed / $this->duration;
                $progress = $this->easeProgress($progress, $easing);

                return $this->normalize(
                    $this->from + (($this->to - $this->from) * $progress)
                );
            }

            public function duration(): float
            {
                return $this->duration;
            }

            public function remaining(): float
            {
                if ($this->complete) {
                    return 0.0;
                }

                return $this->duration - $this->elapsed;
            }

            public function isComplete(): bool
            {
                if ($this->delay > 0.0) {
                    return false;
                }

                if (!$this->complete) {
                    return false;
                }

                if ($this->repeatsDone < $this->repeatCount) {
                    return false;
                }

                if ($this->parallel !== null && !$this->parallel->isComplete()) {
                    return false;
                }

                return $this->next === null || $this->next->isComplete();
            }

            public function reset(): void
            {
                $this->elapsed = 0.0;
                $this->complete = $this->duration == 0.0;
                $this->paused = false;
                $this->repeatsDone = 0;
                $this->delay = $this->initialDelay;

                if ($this->parallel !== null) {
                    $this->parallel->reset();
                }

                if ($this->next !== null) {
                    $this->next->reset();
                }
            }

            public function reverse(): void
            {
                $temporary = $this->from;
                $this->from = $this->to;
                $this->to = $temporary;
                $this->reset();

                if ($this->parallel !== null) {
                    $this->parallel->reverse();
                }
            }
        }

        final class Vector2Tween
        {
            private Tween $x;
            private Tween $y;

            public function __construct(
                Vector2 $from,
                Vector2 $to,
                float $duration
            ) {
                $this->x = Tween::of($from->x, $to->x, $duration);
                $this->y = Tween::of($from->y, $to->y, $duration);
            }

            public static function between(
                Vector2 $from,
                Vector2 $to,
                float $duration
            ): Vector2Tween {
                return new Vector2Tween($from, $to, $duration);
            }

            public function update(float $delta): void
            {
                $this->x->update($delta);
                $this->y->update($delta);
            }

            public function value(): Vector2
            {
                return new Vector2($this->x->value(), $this->y->value());
            }

            public function easedValue(): Vector2
            {
                return new Vector2(
                    $this->x->easedValue(),
                    $this->y->easedValue()
                );
            }

            public function isComplete(): bool
            {
                return $this->x->isComplete() && $this->y->isComplete();
            }

            public function reset(): void
            {
                $this->x->reset();
                $this->y->reset();
            }

            public function reverse(): void
            {
                $this->x->reverse();
                $this->y->reverse();
            }
        }

        final class ColorTween
        {
            private Tween $red;
            private Tween $green;
            private Tween $blue;
            private Tween $alpha;

            public function __construct(Color $from, Color $to, float $duration)
            {
                $this->red = Tween::of($from->r, $to->r, $duration);
                $this->green = Tween::of($from->g, $to->g, $duration);
                $this->blue = Tween::of($from->b, $to->b, $duration);
                $this->alpha = Tween::of($from->a, $to->a, $duration);
            }

            public static function between(
                Color $from,
                Color $to,
                float $duration
            ): ColorTween {
                return new ColorTween($from, $to, $duration);
            }

            public function setEasing(string $easing): ColorTween
            {
                $this->red->setEasing($easing);
                $this->green->setEasing($easing);
                $this->blue->setEasing($easing);
                $this->alpha->setEasing($easing);

                return $this;
            }

            public function delay(float $seconds): ColorTween
            {
                $this->red->delay($seconds);
                $this->green->delay($seconds);
                $this->blue->delay($seconds);
                $this->alpha->delay($seconds);

                return $this;
            }

            public function update(float $delta): void
            {
                $this->red->update($delta);
                $this->green->update($delta);
                $this->blue->update($delta);
                $this->alpha->update($delta);
            }

            public function value(): Color
            {
                return new Color(
                    $this->red->value(),
                    $this->green->value(),
                    $this->blue->value(),
                    $this->alpha->value()
                );
            }

            public function easedValue(): Color
            {
                return new Color(
                    $this->red->easedValue(),
                    $this->green->easedValue(),
                    $this->blue->easedValue(),
                    $this->alpha->easedValue()
                );
            }

            public function isComplete(): bool
            {
                return $this->red->isComplete()
                    && $this->green->isComplete()
                    && $this->blue->isComplete()
                    && $this->alpha->isComplete();
            }

            public function reset(): void
            {
                $this->red->reset();
                $this->green->reset();
                $this->blue->reset();
                $this->alpha->reset();
            }

            public function reverse(): void
            {
                $this->red->reverse();
                $this->green->reverse();
                $this->blue->reverse();
                $this->alpha->reverse();
            }
        }

        final class GameArea extends Widget
        {
            public function __construct(int $width, int $height)
            {
                $this->handle = ui_game_area($width, $height);
            }
        }

        final class Canvas
        {
            private int $handle;

            public function __construct(int $handle)
            {
                $this->handle = $handle;
            }

            public function width(): int
            {
                return game_canvas_width($this->handle);
            }

            public function height(): int
            {
                return game_canvas_height($this->handle);
            }

            public function clear(Color $color): void
            {
                game_clear($this->handle, $color->r, $color->g, $color->b, $color->a);
            }

            public function rect(
                float $x,
                float $y,
                float $width,
                float $height,
                Color $color,
                bool $filled
            ): void {
                game_rect(
                    $this->handle,
                    $x,
                    $y,
                    $width,
                    $height,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a,
                    $filled
                );
            }

            public function outline(
                float $x,
                float $y,
                float $width,
                float $height,
                Color $color
            ): void {
                $this->rect($x, $y, $width, $height, $color, false);
            }

            public function circle(
                float $x,
                float $y,
                float $radius,
                Color $color,
                bool $filled
            ): void {
                game_circle(
                    $this->handle,
                    $x,
                    $y,
                    $radius,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a,
                    $filled
                );
            }

            public function line(
                float $x1,
                float $y1,
                float $x2,
                float $y2,
                Color $color,
                float $width
            ): void {
                game_line(
                    $this->handle,
                    $x1,
                    $y1,
                    $x2,
                    $y2,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a,
                    $width
                );
            }

            public function text(
                string $text,
                float $x,
                float $y,
                float $size,
                Color $color
            ): void {
                game_text(
                    $this->handle,
                    $text,
                    $x,
                    $y,
                    $size,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a
                );
            }

            public function push(): void
            {
                game_push($this->handle);
            }

            public function pop(): void
            {
                game_pop($this->handle);
            }

            public function translate(float $x, float $y): void
            {
                game_translate($this->handle, $x, $y);
            }

            public function scale(float $x, float $y): void
            {
                game_scale($this->handle, $x, $y);
            }

            public function rotate(float $radians): void
            {
                game_rotate($this->handle, $radians);
            }

            public function image(
                string $path,
                float $x,
                float $y,
                float $width,
                float $height
            ): bool {
                return game_draw_image(
                    $this->handle,
                    $path,
                    $x,
                    $y,
                    $width,
                    $height
                );
            }

            public function imagePart(
                string $path,
                float $sourceX,
                float $sourceY,
                float $sourceWidth,
                float $sourceHeight,
                float $x,
                float $y,
                float $width,
                float $height
            ): bool {
                return game_draw_image_part(
                    $this->handle,
                    $path,
                    $sourceX,
                    $sourceY,
                    $sourceWidth,
                    $sourceHeight,
                    $x,
                    $y,
                    $width,
                    $height
                );
            }

            public function imagePartAlpha(
                string $path,
                float $sourceX,
                float $sourceY,
                float $sourceWidth,
                float $sourceHeight,
                float $x,
                float $y,
                float $width,
                float $height,
                float $alpha
            ): bool {
                return game_draw_image_part_alpha(
                    $this->handle,
                    $path,
                    $sourceX,
                    $sourceY,
                    $sourceWidth,
                    $sourceHeight,
                    $x,
                    $y,
                    $width,
                    $height,
                    $alpha
                );
            }
        }

        final class Texture
        {
            private string $path;
            private int $width;
            private int $height;

            public function __construct(string $path)
            {
                $this->path = $path;
                $this->width = game_image_width($path);
                $this->height = game_image_height($path);
            }

            public function path(): string
            {
                return $this->path;
            }

            public function width(): int
            {
                return $this->width;
            }

            public function height(): int
            {
                return $this->height;
            }

            public function draw(
                Canvas $canvas,
                float $x,
                float $y,
                float $width,
                float $height
            ): bool {
                return $canvas->image($this->path, $x, $y, $width, $height);
            }
        }

        final class Sprite
        {
            public Texture $texture;
            public Vector2 $position;
            public float $width;
            public float $height;
            public bool $visible;
            public float $opacity;

            public function __construct(
                Texture $texture,
                float $x,
                float $y,
                float $width,
                float $height
            ) {
                $this->texture = $texture;
                $this->position = new Vector2($x, $y);
                $this->width = $width;
                $this->height = $height;
                $this->visible = true;
                $this->opacity = 1.0;
            }

            public function setOpacity(float $opacity): void
            {
                if ($opacity < 0.0) {
                    $opacity = 0.0;
                }

                if ($opacity > 1.0) {
                    $opacity = 1.0;
                }

                $this->opacity = $opacity;
            }

            public function draw(Canvas $canvas): void
            {
                if (!$this->visible) {
                    return;
                }

                if ($this->opacity >= 0.999) {
                    $canvas->image(
                        $this->texture->path(),
                        $this->position->x,
                        $this->position->y,
                        $this->width,
                        $this->height
                    );

                    return;
                }

                $canvas->imagePartAlpha(
                    $this->texture->path(),
                    0.0,
                    0.0,
                    floatval($this->texture->width()),
                    floatval($this->texture->height()),
                    $this->position->x,
                    $this->position->y,
                    $this->width,
                    $this->height,
                    $this->opacity
                );
            }
        }

        final class Tilemap
        {
            private int $columns;
            private int $rows;
            private array<int> $tiles;
            private int $tileWidth;
            private int $tileHeight;

            public function __construct(
                int $columns,
                int $rows,
                array<int> $tiles,
                int $tileWidth,
                int $tileHeight
            ) {
                if ($columns <= 0 || $rows <= 0) {
                    throw new RuntimeException('dimensions de tilemap invalides');
                }

                if ($tileWidth <= 0 || $tileHeight <= 0) {
                    throw new RuntimeException('taille de tuile invalide');
                }

                if (count($tiles) !== $columns * $rows) {
                    throw new RuntimeException('nombre de tuiles incohérent');
                }

                $this->columns = $columns;
                $this->rows = $rows;
                $this->tiles = $tiles;
                $this->tileWidth = $tileWidth;
                $this->tileHeight = $tileHeight;
            }

            public static function fromRows(
                array<string> $rows,
                int $tileWidth,
                int $tileHeight
            ): Tilemap {
                if (count($rows) === 0) {
                    throw new RuntimeException('tilemap vide');
                }

                $columns = strlen($rows[0]);

                if ($columns === 0) {
                    throw new RuntimeException('tilemap vide');
                }

                $tiles = [];

                for ($row = 0; $row < count($rows); $row = $row + 1) {
                    if (strlen($rows[$row]) !== $columns) {
                        throw new RuntimeException('lignes de tilemap incohérentes');
                    }

                    for ($column = 0; $column < $columns; $column = $column + 1) {
                        $character = substr_len($rows[$row], $column, 1);
                        $tiles[] = self::tileIndex($character);
                    }
                }

                return new Tilemap(
                    $columns,
                    count($rows),
                    $tiles,
                    $tileWidth,
                    $tileHeight
                );
            }

            public static function tileIndex(string $character): int
            {
                if ($character === '0') { return 0; }
                if ($character === '1') { return 1; }
                if ($character === '2') { return 2; }
                if ($character === '3') { return 3; }
                if ($character === '4') { return 4; }
                if ($character === '5') { return 5; }
                if ($character === '6') { return 6; }
                if ($character === '7') { return 7; }
                if ($character === '8') { return 8; }
                if ($character === '9') { return 9; }
                if ($character === 'a' || $character === 'A') { return 10; }
                if ($character === 'b' || $character === 'B') { return 11; }
                if ($character === 'c' || $character === 'C') { return 12; }
                if ($character === 'd' || $character === 'D') { return 13; }
                if ($character === 'e' || $character === 'E') { return 14; }
                if ($character === 'f' || $character === 'F') { return 15; }

                throw new RuntimeException('tuile invalide : ' . $character);
            }

            public static function filled(
                int $columns,
                int $rows,
                int $tile,
                int $tileWidth,
                int $tileHeight
            ): Tilemap {
                $tiles = [];
                $count = $columns * $rows;

                for ($index = 0; $index < $count; $index = $index + 1) {
                    $tiles[] = $tile;
                }

                return new Tilemap($columns, $rows, $tiles, $tileWidth, $tileHeight);
            }

            public function columns(): int
            {
                return $this->columns;
            }

            public function rows(): int
            {
                return $this->rows;
            }

            public function tileWidth(): int
            {
                return $this->tileWidth;
            }

            public function tileHeight(): int
            {
                return $this->tileHeight;
            }

            public function at(int $column, int $row): int
            {
                if ($column < 0
                    || $column >= $this->columns
                    || $row < 0
                    || $row >= $this->rows) {
                    return -1;
                }

                $tiles = $this->tiles;

                return $tiles[$row * $this->columns + $column];
            }

            public function set(int $column, int $row, int $tile): void
            {
                if ($column >= 0
                    && $column < $this->columns
                    && $row >= 0
                    && $row < $this->rows) {
                    $tiles = $this->tiles;
                    $tiles[$row * $this->columns + $column] = $tile;
                    $this->tiles = $tiles;
                }
            }

            public function isSolid(
                int $column,
                int $row,
                array<int> $solidTiles
            ): bool {
                if ($column < 0
                    || $column >= $this->columns
                    || $row < 0
                    || $row >= $this->rows) {
                    return true;
                }

                $tile = $this->at($column, $row);

                for ($index = 0; $index < count($solidTiles); $index = $index + 1) {
                    if ($solidTiles[$index] === $tile) {
                        return true;
                    }
                }

                return false;
            }

            public function draw(
                Canvas $canvas,
                Texture $texture,
                int $textureColumns,
                float $scale
            ): void {
                $this->drawWithOpacity(
                    $canvas,
                    $texture,
                    $textureColumns,
                    $scale,
                    1.0
                );
            }

            public function drawWithOpacity(
                Canvas $canvas,
                Texture $texture,
                int $textureColumns,
                float $scale,
                float $opacity
            ): void {
                if ($textureColumns <= 0 || $scale <= 0.0) {
                    throw new RuntimeException('paramètres de tilemap invalides');
                }

                if ($opacity < 0.0) {
                    $opacity = 0.0;
                }

                if ($opacity > 1.0) {
                    $opacity = 1.0;
                }

                for ($row = 0; $row < $this->rows; $row = $row + 1) {
                    for ($column = 0; $column < $this->columns; $column = $column + 1) {
                        $tile = $this->at($column, $row);

                        if ($tile >= 0) {
                            $sourceX = ($tile % $textureColumns) * $this->tileWidth;
                            $sourceY = intdiv($tile, $textureColumns) * $this->tileHeight;
                            $x = floatval($column) * floatval($this->tileWidth) * $scale;
                            $y = floatval($row) * floatval($this->tileHeight) * $scale;
                            $width = floatval($this->tileWidth) * $scale;
                            $height = floatval($this->tileHeight) * $scale;

                            $canvas->imagePartAlpha(
                                $texture->path(),
                                floatval($sourceX),
                                floatval($sourceY),
                                floatval($this->tileWidth),
                                floatval($this->tileHeight),
                                $x,
                                $y,
                                $width,
                                $height,
                                $opacity
                            );
                        }
                    }
                }
            }

            public function rectCollides(
                Rect $rect,
                array<int> $solidTiles,
                float $scale
            ): bool {
                if ($scale <= 0.0) {
                    return true;
                }

                $tileWidth = floatval($this->tileWidth) * $scale;
                $tileHeight = floatval($this->tileHeight) * $scale;
                $startColumn = intval(floor($rect->x / $tileWidth));
                $endColumn = intval(floor(($rect->x + $rect->width) / $tileWidth));
                $startRow = intval(floor($rect->y / $tileHeight));
                $endRow = intval(floor(($rect->y + $rect->height) / $tileHeight));

                for ($row = $startRow; $row <= $endRow; $row = $row + 1) {
                    for ($column = $startColumn; $column <= $endColumn; $column = $column + 1) {
                        if ($this->isSolid($column, $row, $solidTiles)) {
                            return true;
                        }
                    }
                }

                return false;
            }
        }

        final class Animation
        {
            private Texture $texture;
            private int $frameWidth;
            private int $frameHeight;
            private int $frameCount;
            private float $frameDuration;
            private bool $loop;
            private int $currentFrame;
            private float $elapsed;
            private bool $playing;
            private float $opacity;

            public function __construct(
                Texture $texture,
                int $frameWidth,
                int $frameHeight,
                int $frameCount,
                float $frameDuration,
                bool $loop
            ) {
                if ($frameWidth <= 0 || $frameHeight <= 0 || $frameCount <= 0) {
                    throw new RuntimeException('animation invalide');
                }

                if ($frameDuration <= 0.0) {
                    throw new RuntimeException('durée de frame invalide');
                }

                $this->texture = $texture;
                $this->frameWidth = $frameWidth;
                $this->frameHeight = $frameHeight;
                $this->frameCount = $frameCount;
                $this->frameDuration = $frameDuration;
                $this->loop = $loop;
                $this->currentFrame = 0;
                $this->elapsed = 0.0;
                $this->playing = true;
                $this->opacity = 1.0;
            }

            public function setOpacity(float $opacity): void
            {
                if ($opacity < 0.0) {
                    $opacity = 0.0;
                }

                if ($opacity > 1.0) {
                    $opacity = 1.0;
                }

                $this->opacity = $opacity;
            }

            public function opacity(): float
            {
                return $this->opacity;
            }

            public function update(float $delta): void
            {
                if (!$this->playing) {
                    return;
                }

                $this->elapsed = $this->elapsed + $delta;

                while ($this->elapsed >= $this->frameDuration) {
                    $this->elapsed = $this->elapsed - $this->frameDuration;
                    $this->currentFrame = $this->currentFrame + 1;

                    if ($this->currentFrame >= $this->frameCount) {
                        if ($this->loop) {
                            $this->currentFrame = 0;
                        } else {
                            $this->currentFrame = $this->frameCount - 1;
                            $this->playing = false;
                        }
                    }
                }
            }

            public function frame(): int
            {
                return $this->currentFrame;
            }

            public function frameCount(): int
            {
                return $this->frameCount;
            }

            public function isPlaying(): bool
            {
                return $this->playing;
            }

            public function play(): void
            {
                $this->playing = true;
            }

            public function stop(): void
            {
                $this->playing = false;
            }

            public function reset(): void
            {
                $this->currentFrame = 0;
                $this->elapsed = 0.0;
            }

            public function draw(
                Canvas $canvas,
                float $x,
                float $y,
                float $width,
                float $height
            ): void {
                $this->drawWithOpacity($canvas, $x, $y, $width, $height, $this->opacity);
            }

            public function drawWithOpacity(
                Canvas $canvas,
                float $x,
                float $y,
                float $width,
                float $height,
                float $opacity
            ): void {
                $sourceX = $this->currentFrame * $this->frameWidth;

                if ($opacity < 0.0) {
                    $opacity = 0.0;
                }

                if ($opacity > 1.0) {
                    $opacity = 1.0;
                }

                $canvas->imagePartAlpha(
                    $this->texture->path(),
                    floatval($sourceX),
                    0.0,
                    floatval($this->frameWidth),
                    floatval($this->frameHeight),
                    $x,
                    $y,
                    $width,
                    $height,
                    $opacity
                );
            }
        }

        final class AnimatedSprite
        {
            public Animation $animation;
            public Vector2 $position;
            public float $width;
            public float $height;
            public bool $visible;
            public float $opacity;

            public function __construct(
                Animation $animation,
                float $x,
                float $y,
                float $width,
                float $height
            ) {
                $this->animation = $animation;
                $this->position = new Vector2($x, $y);
                $this->width = $width;
                $this->height = $height;
                $this->visible = true;
                $this->opacity = 1.0;
            }

            public function update(float $delta): void
            {
                $this->animation->update($delta);
            }

            public function setOpacity(float $opacity): void
            {
                if ($opacity < 0.0) {
                    $opacity = 0.0;
                }

                if ($opacity > 1.0) {
                    $opacity = 1.0;
                }

                $this->opacity = $opacity;
            }

            public function draw(Canvas $canvas): void
            {
                if ($this->visible) {
                    $this->animation->drawWithOpacity(
                        $canvas,
                        $this->position->x,
                        $this->position->y,
                        $this->width,
                        $this->height,
                        $this->animation->opacity() * $this->opacity
                    );
                }
            }

            public function bounds(): Rect
            {
                return new Rect(
                    $this->position->x,
                    $this->position->y,
                    $this->width,
                    $this->height
                );
            }
        }

        final class Collision
        {
            public static function aabb(Rect $a, Rect $b): bool
            {
                return $a->intersects($b);
            }

            public static function pointInRect(float $x, float $y, Rect $rect): bool
            {
                return $rect->contains($x, $y);
            }

            public static function circleRect(
                float $x,
                float $y,
                float $radius,
                Rect $rect
            ): bool {
                $nearestX = $x;

                if ($nearestX < $rect->x) {
                    $nearestX = $rect->x;
                }

                if ($nearestX > $rect->x + $rect->width) {
                    $nearestX = $rect->x + $rect->width;
                }

                $nearestY = $y;

                if ($nearestY < $rect->y) {
                    $nearestY = $rect->y;
                }

                if ($nearestY > $rect->y + $rect->height) {
                    $nearestY = $rect->y + $rect->height;
                }

                $dx = $x - $nearestX;
                $dy = $y - $nearestY;

                return ($dx * $dx + $dy * $dy) <= ($radius * $radius);
            }

            public static function circleCircle(
                float $x1,
                float $y1,
                float $r1,
                float $x2,
                float $y2,
                float $r2
            ): bool {
                $dx = $x1 - $x2;
                $dy = $y1 - $y2;
                $radius = $r1 + $r2;

                return ($dx * $dx + $dy * $dy) <= ($radius * $radius);
            }

            public static function resolveAabb(Rect $a, Rect $b): Vector2
            {
                $aRight = $a->x + $a->width;
                $bRight = $b->x + $b->width;
                $right = $aRight;

                if ($bRight < $right) {
                    $right = $bRight;
                }

                $left = $a->x;

                if ($b->x > $left) {
                    $left = $b->x;
                }

                $aBottom = $a->y + $a->height;
                $bBottom = $b->y + $b->height;
                $bottom = $aBottom;

                if ($bBottom < $bottom) {
                    $bottom = $bBottom;
                }

                $top = $a->y;

                if ($b->y > $top) {
                    $top = $b->y;
                }

                $overlapX = $right - $left;
                $overlapY = $bottom - $top;

                if ($overlapX <= 0.0 || $overlapY <= 0.0) {
                    return new Vector2(0.0, 0.0);
                }

                if ($overlapX < $overlapY) {
                    $direction = 1.0;
                    $aCenter = $a->x + ($a->width / 2.0);
                    $bCenter = $b->x + ($b->width / 2.0);

                    if ($aCenter < $bCenter) {
                        $direction = -1.0;
                    }

                    return new Vector2($overlapX * $direction, 0.0);
                }

                $direction = 1.0;
                $aCenter = $a->y + ($a->height / 2.0);
                $bCenter = $b->y + ($b->height / 2.0);

                if ($aCenter < $bCenter) {
                    $direction = -1.0;
                }

                return new Vector2(0.0, $overlapY * $direction);
            }
        }

        final class Input
        {
            public static function keyDown(string $key): bool
            {
                return game_key_down($key);
            }

            public static function mouseX(): float
            {
                return game_mouse_x();
            }

            public static function mouseY(): float
            {
                return game_mouse_y();
            }

            public static function mouseDown(int $button): bool
            {
                return game_mouse_down($button);
            }
        }

        final class Game
        {
            private Application $app;
            private Window $window;
            private GameArea $area;

            public function __construct(
                string $appId,
                string $title,
                int $width,
                int $height
            ) {
                $this->app = new Application($appId);
                $this->window = new Window($title, $width, $height);
                $this->area = new GameArea($width, $height);
                $this->window->setChild($this->area);
                $this->window->present();
            }

            public function onDraw(callable(Canvas):void $callback): void
            {
                ui_game_on_draw_closure(
                    $this->area->handle,
                    function (int $handle) use ($callback): void {
                        $callback(new Canvas($handle));
                    }
                );
            }

            public function onUpdate(callable(float):void $callback): void
            {
                ui_game_start_closure(
                    $this->area->handle,
                    function (float $delta) use ($callback): void {
                        $callback($delta);
                    }
                );
            }

            public function run(): void
            {
                ui_game_focus($this->area->handle);
                $this->app->run();
            }

            public function stop(): void
            {
                ui_game_stop();
                $this->app->quit();
            }
        }
        PHP;
}
