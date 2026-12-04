<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude PHP de la couche 3D native (GtkGLArea + OpenGL 3.3).
 *
 * Il est injecté avec `GamePrelude` (pour `Color`) et `UiPrelude` (pour
 * `Application`, `Widget` et `Window`). Le module `gl` fournit les fonctions
 * C `gl_*`.
 */
final class Game3DPrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Game;

        use Application;
        use Widget;
        use Window;

        final class GLArea extends Widget
        {
            public function __construct(int $width, int $height)
            {
                $this->handle = gl_area($width, $height);
            }
        }

        final class Canvas3D
        {
            private int $handle;

            public function __construct(int $handle)
            {
                $this->handle = $handle;
            }

            public function clear(Color $color): void
            {
                gl_clear(
                    $this->handle,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a
                );
            }

            public function camera(
                float $eyeX,
                float $eyeY,
                float $eyeZ,
                float $targetX,
                float $targetY,
                float $targetZ,
                float $fov,
                float $near,
                float $far
            ): void {
                gl_camera(
                    $this->handle,
                    $eyeX,
                    $eyeY,
                    $eyeZ,
                    $targetX,
                    $targetY,
                    $targetZ,
                    $fov,
                    $near,
                    $far
                );
            }

            public function cube(
                float $x,
                float $y,
                float $z,
                float $size,
                Color $color
            ): void {
                gl_cube(
                    $this->handle,
                    $x,
                    $y,
                    $z,
                    $size,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a
                );
            }

            public function cubeRotated(
                float $x,
                float $y,
                float $z,
                float $size,
                float $rx,
                float $ry,
                float $rz,
                Color $color
            ): void {
                gl_cube_rotated(
                    $this->handle,
                    $x,
                    $y,
                    $z,
                    $size,
                    $rx,
                    $ry,
                    $rz,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a
                );
            }

            public function line(
                float $x1,
                float $y1,
                float $z1,
                float $x2,
                float $y2,
                float $z2,
                Color $color
            ): void {
                gl_line(
                    $this->handle,
                    $x1,
                    $y1,
                    $z1,
                    $x2,
                    $y2,
                    $z2,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a
                );
            }

            public function grid(
                float $y,
                float $extent,
                float $step,
                Color $color
            ): void {
                gl_grid(
                    $this->handle,
                    $y,
                    $extent,
                    $step,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a
                );
            }

            public function width(): int
            {
                return gl_width($this->handle);
            }

            public function height(): int
            {
                return gl_height($this->handle);
            }

            public function error(): string
            {
                return gl_error($this->handle);
            }
        }

        final class Game3D
        {
            private Application $app;
            private Window $window;
            private GLArea $area;

            public function __construct(
                string $appId,
                string $title,
                int $width,
                int $height
            ) {
                $this->app = new Application($appId);
                $this->window = new Window($title, $width, $height);
                $this->area = new GLArea($width, $height);
                $this->window->setChild($this->area);
                $this->window->present();
            }

            public function onDraw(callable(Canvas3D):void $callback): void
            {
                gl_on_draw_closure(
                    $this->area->handle,
                    function (int $handle) use ($callback): void {
                        $callback(new Canvas3D($handle));
                    }
                );
            }

            public function onUpdate(callable(float):void $callback): void
            {
                gl_on_update_closure(
                    $this->area->handle,
                    function (float $delta) use ($callback): void {
                        $callback($delta);
                    }
                );
            }

            public function run(): void
            {
                gl_focus($this->area->handle);
                gl_start($this->area->handle);
                $this->app->run();
            }

            public function stop(): void
            {
                gl_stop($this->area->handle);
                $this->app->quit();
            }
        }
        PHP;
}
