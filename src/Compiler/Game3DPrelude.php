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

        final class Node3D
        {
            public string $name;
            public Vector3 $position;
            public Vector3 $rotation;
            public Vector3 $scale;
            public ?Node3D $parentNode;
            public ?Node3D $firstChild;
            public ?Node3D $nextSibling;

            public function __construct(
                string $name,
                float $x,
                float $y,
                float $z
            ) {
                $this->name = $name;
                $this->position = new Vector3($x, $y, $z);
                $this->rotation = new Vector3(0.0, 0.0, 0.0);
                $this->scale = new Vector3(1.0, 1.0, 1.0);
                $this->parentNode = null;
                $this->firstChild = null;
                $this->nextSibling = null;
            }

            public function addChild(Node3D $child): Node3D
            {
                $child->detach();
                $child->parentNode = $this;
                $child->nextSibling = null;

                if ($this->firstChild === null) {
                    $this->firstChild = $child;

                    return $child;
                }

                $cursor = $this->firstChild;

                while ($cursor->nextSibling !== null) {
                    $cursor = $cursor->nextSibling;
                }

                $cursor->nextSibling = $child;

                return $child;
            }

            public function removeChild(Node3D $child): bool
            {
                if ($this->firstChild !== null
                    && $this->firstChild->name === $child->name
                ) {
                    $this->firstChild = $child->nextSibling;
                    $child->parentNode = null;
                    $child->nextSibling = null;

                    return true;
                }

                $previous = $this->firstChild;

                if ($previous === null) {
                    return false;
                }

                while ($previous->nextSibling !== null) {
                    if ($previous->nextSibling->name === $child->name) {
                        $previous->nextSibling = $child->nextSibling;
                        $child->parentNode = null;
                        $child->nextSibling = null;

                        return true;
                    }

                    $previous = $previous->nextSibling;
                }

                return false;
            }

            public function detach(): void
            {
                if ($this->parentNode !== null) {
                    $this->parentNode->removeChild($this);
                }
            }

            public function childCount(): int
            {
                $count = 0;
                $cursor = $this->firstChild;

                while ($cursor !== null) {
                    $count = $count + 1;
                    $cursor = $cursor->nextSibling;
                }

                return $count;
            }

            public function childAt(int $index): ?Node3D
            {
                if ($index < 0) {
                    return null;
                }

                $cursor = $this->firstChild;
                $position = 0;

                while ($cursor !== null) {
                    if ($position === $index) {
                        return $cursor;
                    }

                    $position = $position + 1;
                    $cursor = $cursor->nextSibling;
                }

                return null;
            }

            public function depth(): int
            {
                $depth = 0;
                $cursor = $this->parentNode;

                while ($cursor !== null) {
                    $depth = $depth + 1;
                    $cursor = $cursor->parentNode;
                }

                return $depth;
            }

            public function translate(
                float $x,
                float $y,
                float $z
            ): Node3D {
                $this->position->x = $this->position->x + $x;
                $this->position->y = $this->position->y + $y;
                $this->position->z = $this->position->z + $z;

                return $this;
            }

            public function worldPosition(): Vector3
            {
                $x = $this->position->x;
                $y = $this->position->y;
                $z = $this->position->z;
                $cursor = $this->parentNode;

                while ($cursor !== null) {
                    $x = $x + $cursor->position->x;
                    $y = $y + $cursor->position->y;
                    $z = $z + $cursor->position->z;
                    $cursor = $cursor->parentNode;
                }

                return new Vector3($x, $y, $z);
            }
        }

        final class Canvas3D
        {
            private int $handle;
            private float $eyeX;
            private float $eyeY;
            private float $eyeZ;
            private array<float> $pendingX;
            private array<float> $pendingY;
            private array<float> $pendingZ;
            private array<float> $pendingSize;
            private array<float> $pendingR;
            private array<float> $pendingG;
            private array<float> $pendingB;
            private array<float> $pendingA;
            private array<string> $pendingTexture;
            private array<int> $pendingOrder;

            public function __construct(int $handle)
            {
                $this->handle = $handle;
                $this->eyeX = 0.0;
                $this->eyeY = 0.0;
                $this->eyeZ = 0.0;
                $this->pendingX = [];
                $this->pendingY = [];
                $this->pendingZ = [];
                $this->pendingSize = [];
                $this->pendingR = [];
                $this->pendingG = [];
                $this->pendingB = [];
                $this->pendingA = [];
                $this->pendingTexture = [];
                $this->pendingOrder = [];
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
                $this->eyeX = $eyeX;
                $this->eyeY = $eyeY;
                $this->eyeZ = $eyeZ;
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

            public function blend(bool $enabled): void
            {
                gl_blend($this->handle, $enabled);
            }

            public function queueCube(
                float $x,
                float $y,
                float $z,
                float $size,
                string $texture,
                Color $color
            ): void {
                $xs = $this->pendingX;
                $xs[] = $x;
                $this->pendingX = $xs;
                $ys = $this->pendingY;
                $ys[] = $y;
                $this->pendingY = $ys;
                $zs = $this->pendingZ;
                $zs[] = $z;
                $this->pendingZ = $zs;
                $sizes = $this->pendingSize;
                $sizes[] = $size;
                $this->pendingSize = $sizes;
                $rs = $this->pendingR;
                $rs[] = $color->r;
                $this->pendingR = $rs;
                $gs = $this->pendingG;
                $gs[] = $color->g;
                $this->pendingG = $gs;
                $bs = $this->pendingB;
                $bs[] = $color->b;
                $this->pendingB = $bs;
                $as = $this->pendingA;
                $as[] = $color->a;
                $this->pendingA = $as;
                $textures = $this->pendingTexture;
                $textures[] = $texture;
                $this->pendingTexture = $textures;
            }

            public function flushCubes(): void
            {
                $xs = $this->pendingX;
                $ys = $this->pendingY;
                $zs = $this->pendingZ;
                $sizes = $this->pendingSize;
                $rs = $this->pendingR;
                $gs = $this->pendingG;
                $bs = $this->pendingB;
                $as = $this->pendingA;
                $textures = $this->pendingTexture;
                $order = $this->pendingOrder;
                $count = count($xs);
                $ex = $this->eyeX;
                $ey = $this->eyeY;
                $ez = $this->eyeZ;

                for ($index = 0; $index < $count; $index = $index + 1) {
                    $order[] = $index;
                }

                for ($index = 1; $index < $count; $index = $index + 1) {
                    $current = $order[$index];
                    $cx = $xs[$current] - $ex;
                    $cy = $ys[$current] - $ey;
                    $cz = $zs[$current] - $ez;
                    $distance = ($cx * $cx) + ($cy * $cy) + ($cz * $cz);
                    $position = $index - 1;
                    $moving = true;

                    while ($position >= 0 && $moving) {
                        $other = $order[$position];
                        $ox = $xs[$other] - $ex;
                        $oy = $ys[$other] - $ey;
                        $oz = $zs[$other] - $ez;
                        $otherDistance = ($ox * $ox) + ($oy * $oy) + ($oz * $oz);

                        if ($otherDistance >= $distance) {
                            $moving = false;
                        } else {
                            $order[$position + 1] = $other;
                            $position = $position - 1;
                        }
                    }

                    $order[$position + 1] = $current;
                }

                for ($index = 0; $index < $count; $index = $index + 1) {
                    $cube = $order[$index];
                    $texture = $textures[$cube];
                    $color = new Color(
                        $rs[$cube],
                        $gs[$cube],
                        $bs[$cube],
                        $as[$cube]
                    );

                    if ($texture === '') {
                        $this->cube(
                            $xs[$cube],
                            $ys[$cube],
                            $zs[$cube],
                            $sizes[$cube],
                            $color
                        );
                    } else {
                        $this->texturedCube(
                            $xs[$cube],
                            $ys[$cube],
                            $zs[$cube],
                            $sizes[$cube],
                            $texture,
                            $color
                        );
                    }
                }

                $this->pendingX = [];
                $this->pendingY = [];
                $this->pendingZ = [];
                $this->pendingSize = [];
                $this->pendingR = [];
                $this->pendingG = [];
                $this->pendingB = [];
                $this->pendingA = [];
                $this->pendingTexture = [];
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

            public function cubeNode(
                Node3D $node,
                float $size,
                Color $color
            ): void {
                $position = $node->worldPosition();
                $this->cube(
                    $position->x,
                    $position->y,
                    $position->z,
                    $size,
                    $color
                );
            }

            public function texturedCube(
                float $x,
                float $y,
                float $z,
                float $size,
                string $path,
                Color $color
            ): void {
                gl_texture_cube(
                    $this->handle,
                    $x,
                    $y,
                    $z,
                    $size,
                    $color->r,
                    $color->g,
                    $color->b,
                    $color->a,
                    $path
                );
            }

            public function cubeRotated(                float $x,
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

            public function lineBetween(
                Node3D $from,
                Node3D $to,
                Color $color
            ): void {
                $start = $from->worldPosition();
                $end = $to->worldPosition();
                $this->line(
                    $start->x,
                    $start->y,
                    $start->z,
                    $end->x,
                    $end->y,
                    $end->z,
                    $color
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

        final class ObjModel
        {
            private array<float> $vertices;
            private array<int> $indices;

            public function __construct()
            {
                $this->vertices = [];
                $this->indices = [];
            }

            public static function load(string $path): ObjModel
            {
                $model = new ObjModel();
                $vertices = $model->vertices;
                $indices = $model->indices;
                $content = fs_read($path);
                $lines = explode("\n", $content);

                foreach ($lines as $line) {
                    $line = trim($line);

                    if ($line !== '' && !str_starts_with($line, '#')) {
                        $parts = explode(' ', $line);

                        if (str_starts_with($line, 'v ')) {
                            $vx = 0.0;
                            $vy = 0.0;
                            $vz = 0.0;
                            $found = 0;

                            foreach ($parts as $index => $token) {
                                if ($index > 0 && $token !== '' && $found < 3) {
                                    if ($found === 0) {
                                        $vx = floatval($token);
                                    } elseif ($found === 1) {
                                        $vy = floatval($token);
                                    } else {
                                        $vz = floatval($token);
                                    }

                                    $found = $found + 1;
                                }
                            }

                            if ($found >= 3) {
                                $vertices[] = $vx;
                                $vertices[] = $vy;
                                $vertices[] = $vz;
                            }
                        } elseif (str_starts_with($line, 'f ')) {
                            $i0 = 0;
                            $i1 = 0;
                            $i2 = 0;
                            $found = 0;

                            foreach ($parts as $index => $token) {
                                if ($index > 0 && $token !== '' && $found < 3) {
                                    $slash = strpos($token, '/');

                                    if ($slash !== -1) {
                                        $token = substr_len($token, 0, $slash);
                                    }

                                    $value = intval($token) - 1;

                                    if ($found === 0) {
                                        $i0 = $value;
                                    } elseif ($found === 1) {
                                        $i1 = $value;
                                    } else {
                                        $i2 = $value;
                                    }

                                    $found = $found + 1;
                                }
                            }

                            if ($found >= 3) {
                                $indices[] = $i0;
                                $indices[] = $i1;
                                $indices[] = $i2;
                            }
                        }
                    }
                }

                $model->vertices = $vertices;
                $model->indices = $indices;

                return $model;
            }

            public function vertexCount(): int
            {
                return intval(count($this->vertices) / 3);
            }

            public function faceCount(): int
            {
                return count($this->indices);
            }

            public function drawWireframe(
                Canvas3D $canvas,
                float $x,
                float $y,
                float $z,
                float $scale,
                Color $color
            ): void {
                $vertices = $this->vertices;
                $indices = $this->indices;
                $count = count($indices);

                for ($index = 0; $index + 2 < $count; $index = $index + 3) {
                    $a = $indices[$index];
                    $next = $index + 1;
                    $b = $indices[$next];
                    $next = $next + 1;
                    $c = $indices[$next];
                    $offsetA = $a * 3;
                    $ax = $vertices[$offsetA];
                    $offsetA = $offsetA + 1;
                    $ay = $vertices[$offsetA];
                    $offsetA = $offsetA + 1;
                    $az = $vertices[$offsetA];
                    $offsetB = $b * 3;
                    $bx = $vertices[$offsetB];
                    $offsetB = $offsetB + 1;
                    $by = $vertices[$offsetB];
                    $offsetB = $offsetB + 1;
                    $bz = $vertices[$offsetB];
                    $offsetC = $c * 3;
                    $cx = $vertices[$offsetC];
                    $offsetC = $offsetC + 1;
                    $cy = $vertices[$offsetC];
                    $offsetC = $offsetC + 1;
                    $cz = $vertices[$offsetC];

                    $canvas->line(
                        $x + ($ax * $scale),
                        $y + ($ay * $scale),
                        $z + ($az * $scale),
                        $x + ($bx * $scale),
                        $y + ($by * $scale),
                        $z + ($bz * $scale),
                        $color
                    );
                    $canvas->line(
                        $x + ($bx * $scale),
                        $y + ($by * $scale),
                        $z + ($bz * $scale),
                        $x + ($cx * $scale),
                        $y + ($cy * $scale),
                        $z + ($cz * $scale),
                        $color
                    );
                    $canvas->line(
                        $x + ($cx * $scale),
                        $y + ($cy * $scale),
                        $z + ($cz * $scale),
                        $x + ($ax * $scale),
                        $y + ($ay * $scale),
                        $z + ($az * $scale),
                        $color
                    );
                }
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
