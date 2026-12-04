<?php

declare(strict_types=1);

/**
 * Jeu 2D natif : GTK4 DrawingArea + Cairo.
 *
 *   bin/cyonima-compile --project=. --php=examples/native-game.php --emit=elf
 *   ./dist/native-game
 */

use Cyonima\Game\Canvas;
use Cyonima\Game\Color;
use Cyonima\Game\Game;
use Cyonima\Game\Input;
use Cyonima\Game\Vector2;

$game = new Game('com.cyonima.game-demo', 'Cyonima Game', 800, 600);
$position = new Vector2(400.0, 300.0);
$speed = 260.0;

$game->onUpdate(function (float $delta) use (&$position, $speed): void {
    if (Input::keyDown('Left')) {
        $position->x = $position->x - $speed * $delta;
    }

    if (Input::keyDown('Right')) {
        $position->x = $position->x + $speed * $delta;
    }

    if (Input::keyDown('Up')) {
        $position->y = $position->y - $speed * $delta;
    }

    if (Input::keyDown('Down')) {
        $position->y = $position->y + $speed * $delta;
    }
});

$game->onDraw(function (Canvas $canvas) use (&$position): void {
    $canvas->clear(new Color(0.04, 0.05, 0.08, 1.0));
    $canvas->text(
        'Cyonima Game — flèches pour déplacer',
        24.0,
        40.0,
        20.0,
        Color::white()
    );
    $canvas->circle(
        $position->x,
        $position->y,
        24.0,
        new Color(0.2, 0.7, 1.0, 1.0),
        true
    );
});

$game->run();
