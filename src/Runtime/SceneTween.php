<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Évaluation d’un tween de scène pour l’aperçu de l’éditeur.
 *
 * Les courbes reprennent celles du runtime natif (`Cyonima\Game\Tween`) afin
 * que l’aperçu GTK et le binaire compilé donnent le même résultat. Le calcul
 * ne modifie jamais le document : il fournit une valeur pour un temps donné.
 */
final class SceneTween
{
    private const PI = 3.14159265358979323846;

    private string $property;

    private float $from;

    private float $to;

    private string $fromColor = '#000000';

    private string $toColor = '#000000';

    private float $duration;

    private float $delay;

    private string $easing;

    private string $mode;

    /** @param array<string, mixed> $tween */
    public function __construct(array $tween)
    {
        $this->property = (string) ($tween['property'] ?? 'opacity');

        if ($this->property === 'color') {
            $this->from = 0.0;
            $this->to = 0.0;
            $this->fromColor = (string) ($tween['from'] ?? '#000000');
            $this->toColor = (string) ($tween['to'] ?? '#000000');
        } else {
            $this->from = (float) ($tween['from'] ?? 0.0);
            $this->to = (float) ($tween['to'] ?? 0.0);
        }

        $this->duration = max(0.05, (float) ($tween['duration'] ?? 1.0));
        $this->delay = max(0.0, (float) ($tween['delay'] ?? 0.0));
        $this->easing = (string) ($tween['easing'] ?? 'linear');
        $this->mode = (string) ($tween['mode'] ?? 'once');
    }

    /** @param array<string, mixed> $tween */
    public static function fromArray(array $tween): self
    {
        return new self($tween);
    }

    public function property(): string
    {
        return $this->property;
    }

    public function valueAt(float $elapsed): float
    {
        if ($elapsed < $this->delay) {
            return $this->from;
        }

        $progress = $this->easedProgress($elapsed);

        if ($this->property === 'color') {
            return $progress;
        }

        $value = $this->from + (($this->to - $this->from) * $progress);

        if ($this->property === 'opacity') {
            return max(0.0, min(1.0, $value));
        }

        return $value;
    }

    public function colorAt(float $elapsed): string
    {
        $progress = $elapsed < $this->delay
            ? 0.0
            : $this->easedProgress($elapsed);
        $from = $this->rgb($this->fromColor);
        $to = $this->rgb($this->toColor);

        return sprintf(
            '#%02x%02x%02x',
            $this->channel($from[0], $to[0], $progress),
            $this->channel($from[1], $to[1], $progress),
            $this->channel($from[2], $to[2], $progress),
        );
    }

    public function isDone(float $elapsed): bool
    {
        return $this->mode === 'once'
            && $elapsed >= $this->delay + $this->duration;
    }

    private function easedProgress(float $elapsed): float
    {
        $time = $elapsed - $this->delay;

        if ($this->mode === 'loop') {
            $time = $this->wrap($time, $this->duration);
        } elseif ($this->mode === 'yoyo') {
            $period = $this->duration * 2.0;
            $time = $this->wrap($time, $period);

            if ($time > $this->duration) {
                $time = $period - $time;
            }
        } elseif ($time > $this->duration) {
            $time = $this->duration;
        }

        return $this->ease($time / $this->duration, $this->easing);
    }

    /** @return array{int, int, int} */
    private function rgb(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0]
                . $hex[1] . $hex[1]
                . $hex[2] . $hex[2];
        }

        if (strlen($hex) !== 6) {
            return [0, 0, 0];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    private function channel(int $from, int $to, float $progress): int
    {
        $value = (int) round($from + (($to - $from) * $progress));

        return max(0, min(255, $value));
    }

    private function wrap(float $time, float $length): float
    {
        if ($length <= 0.0) {
            return 0.0;
        }

        $time = fmod($time, $length);

        return $time < 0.0 ? $time + $length : $time;
    }

    private function ease(float $progress, string $easing): float
    {
        if ($progress < 0.0) {
            $progress = 0.0;
        }

        if ($progress > 1.0) {
            $progress = 1.0;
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
            if ($progress <= 0.0 || $progress >= 1.0) {
                return $progress;
            }

            $wave = (2.0 * self::PI) / 3.0;

            return pow(2.0, -10.0 * $progress)
                * sin(($progress * 10.0 - 0.75) * $wave)
                + 1.0;
        }

        if ($easing === 'elastic-in') {
            if ($progress <= 0.0 || $progress >= 1.0) {
                return $progress;
            }

            $wave = (2.0 * self::PI) / 3.0;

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
}
