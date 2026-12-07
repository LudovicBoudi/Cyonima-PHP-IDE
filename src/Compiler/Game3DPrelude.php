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

        final class Vector3
        {
            public float $x;
            public float $y;
            public float $z;

            public function __construct(float $x, float $y, float $z)
            {
                $this->x = $x;
                $this->y = $y;
                $this->z = $z;
            }

            public function add(Vector3 $other): Vector3
            {
                return new Vector3(
                    $this->x + $other->x,
                    $this->y + $other->y,
                    $this->z + $other->z
                );
            }

            public function subtract(Vector3 $other): Vector3
            {
                return new Vector3(
                    $this->x - $other->x,
                    $this->y - $other->y,
                    $this->z - $other->z
                );
            }

            public function multiply(float $factor): Vector3
            {
                return new Vector3(
                    $this->x * $factor,
                    $this->y * $factor,
                    $this->z * $factor
                );
            }

            public function length(): float
            {
                return sqrt(
                    ($this->x * $this->x)
                    + ($this->y * $this->y)
                    + ($this->z * $this->z)
                );
            }

            public function distanceTo(Vector3 $other): float
            {
                return $this->subtract($other)->length();
            }
        }

        final class Aabb3D
        {
            public float $x;
            public float $y;
            public float $z;
            public float $width;
            public float $height;
            public float $depth;

            public function __construct(
                float $x,
                float $y,
                float $z,
                float $width,
                float $height,
                float $depth
            ) {
                $this->x = $x;
                $this->y = $y;
                $this->z = $z;
                $this->width = $width;
                $this->height = $height;
                $this->depth = $depth;
            }

            public function contains(float $x, float $y, float $z): bool
            {
                return $x >= $this->x
                    && $x <= $this->x + $this->width
                    && $y >= $this->y
                    && $y <= $this->y + $this->height
                    && $z >= $this->z
                    && $z <= $this->z + $this->depth;
            }

            public function intersects(Aabb3D $other): bool
            {
                return $this->x < $other->x + $other->width
                    && $this->x + $this->width > $other->x
                    && $this->y < $other->y + $other->height
                    && $this->y + $this->height > $other->y
                    && $this->z < $other->z + $other->depth
                    && $this->z + $this->depth > $other->z;
            }

            public function center(): Vector3
            {
                return new Vector3(
                    $this->x + ($this->width / 2.0),
                    $this->y + ($this->height / 2.0),
                    $this->z + ($this->depth / 2.0)
                );
            }
        }

        final class Collision3D
        {
            public static function aabb(Aabb3D $a, Aabb3D $b): bool
            {
                return $a->intersects($b);
            }

            public static function sphereAabb(
                float $x,
                float $y,
                float $z,
                float $radius,
                Aabb3D $box
            ): bool {
                $nearestX = $x;

                if ($nearestX < $box->x) {
                    $nearestX = $box->x;
                }

                if ($nearestX > $box->x + $box->width) {
                    $nearestX = $box->x + $box->width;
                }

                $nearestY = $y;

                if ($nearestY < $box->y) {
                    $nearestY = $box->y;
                }

                if ($nearestY > $box->y + $box->height) {
                    $nearestY = $box->y + $box->height;
                }

                $nearestZ = $z;

                if ($nearestZ < $box->z) {
                    $nearestZ = $box->z;
                }

                if ($nearestZ > $box->z + $box->depth) {
                    $nearestZ = $box->z + $box->depth;
                }

                return self::distance($x, $y, $z, $nearestX, $nearestY, $nearestZ)
                    <= $radius;
            }

            public static function distance(
                float $x1,
                float $y1,
                float $z1,
                float $x2,
                float $y2,
                float $z2
            ): float {
                $dx = $x2 - $x1;
                $dy = $y2 - $y1;
                $dz = $z2 - $z1;

                return sqrt(($dx * $dx) + ($dy * $dy) + ($dz * $dz));
            }

            public static function resolveAabb(Aabb3D $moving, Aabb3D $solid): Vector3
            {
                if (!$moving->intersects($solid)) {
                    return new Vector3(0.0, 0.0, 0.0);
                }

                $right = $moving->x + $moving->width;

                if ($solid->x + $solid->width < $right) {
                    $right = $solid->x + $solid->width;
                }

                $left = $moving->x;

                if ($solid->x > $left) {
                    $left = $solid->x;
                }

                $top = $moving->y + $moving->height;

                if ($solid->y + $solid->height < $top) {
                    $top = $solid->y + $solid->height;
                }

                $bottom = $moving->y;

                if ($solid->y > $bottom) {
                    $bottom = $solid->y;
                }

                $front = $moving->z + $moving->depth;

                if ($solid->z + $solid->depth < $front) {
                    $front = $solid->z + $solid->depth;
                }

                $back = $moving->z;

                if ($solid->z > $back) {
                    $back = $solid->z;
                }

                $overlapX = $right - $left;
                $overlapY = $top - $bottom;
                $overlapZ = $front - $back;
                $movingCenter = $moving->center();
                $solidCenter = $solid->center();

                if ($overlapX <= $overlapY && $overlapX <= $overlapZ) {
                    if ($movingCenter->x < $solidCenter->x) {
                        return new Vector3(-$overlapX, 0.0, 0.0);
                    }

                    return new Vector3($overlapX, 0.0, 0.0);
                }

                if ($overlapY <= $overlapZ) {
                    if ($movingCenter->y < $solidCenter->y) {
                        return new Vector3(0.0, -$overlapY, 0.0);
                    }

                    return new Vector3(0.0, $overlapY, 0.0);
                }

                if ($movingCenter->z < $solidCenter->z) {
                    return new Vector3(0.0, 0.0, -$overlapZ);
                }

                return new Vector3(0.0, 0.0, $overlapZ);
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

            public function light(
                float $x,
                float $y,
                float $z,
                float $ambient
            ): void {
                gl_light($this->handle, $x, $y, $z, $ambient);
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
