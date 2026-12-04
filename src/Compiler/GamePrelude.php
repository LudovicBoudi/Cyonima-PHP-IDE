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
            }

            public function draw(Canvas $canvas): void
            {
                if ($this->visible) {
                    $canvas->image(
                        $this->texture->path(),
                        $this->position->x,
                        $this->position->y,
                        $this->width,
                        $this->height
                    );
                }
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
