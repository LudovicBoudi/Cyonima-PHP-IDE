<?php

declare(strict_types=1);

/**
 * Jeu 3D natif : GtkGLArea + OpenGL 3.3 (libepoxy).
 *
 *   bin/cyonima-compile --project=. --php=examples/native-game-3d.php --emit=elf
 *   ./dist/native-game-3d
 */

use Cyonima\Game\Canvas3D;
use Cyonima\Game\Color;
use Cyonima\Game\Game3D;

$game = new Game3D('com.cyonima.game-3d', 'Cyonima 3D', 800, 600);
$angle = 0.0;

$game->onUpdate(function (float $delta) use (&$angle): void {
    $angle = $angle + ($delta * 0.8);
});

$game->onDraw(function (Canvas3D $canvas) use (&$angle): void {
    $canvas->clear(new Color(0.03, 0.04, 0.07, 1.0));
    $canvas->light(-0.4, -0.8, -0.6, 0.3);
    $canvas->camera(
        7.0,
        5.0,
        10.0,
        0.0,
        1.0,
        0.0,
        55.0,
        0.1,
        200.0
    );

    $canvas->grid(0.0, 8.0, 1.0, new Color(0.18, 0.22, 0.30, 1.0));
    $canvas->cube(0.0, 1.0, 0.0, 1.8, new Color(0.24, 0.86, 0.59, 1.0));
    $canvas->cubeRotated(
        -2.5,
        0.9,
        1.5,
        1.2,
        $angle,
        $angle * 0.7,
        0.0,
        new Color(1.0, 0.55, 0.25, 1.0)
    );
    $canvas->cubeRotated(
        2.5,
        0.6,
        -1.0,
        0.9,
        $angle * 0.5,
        $angle,
        0.4,
        new Color(0.35, 0.65, 1.0, 1.0)
    );
    $canvas->line(0.0, 0.05, 0.0, 3.0, 0.05, 0.0, Color::white());
});

$game->run();
