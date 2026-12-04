<?php

declare(strict_types=1);

/**
 * Jeu 2D natif avec manette (libmanette).
 *
 *   bin/cyonima-compile --project=. --php=examples/native-game-gamepad.php --emit=elf
 *   ./dist/native-game-gamepad
 */

use Cyonima\Game\Canvas;
use Cyonima\Game\Color;
use Cyonima\Game\Game;
use Cyonima\Game\Gamepad;

$game = new Game('com.cyonima.game-gamepad', 'Cyonima Gamepad', 800, 600);
$position = 300.0;
$speed = 240.0;

$game->onUpdate(function (float $delta) use (&$position, $speed): void {
    $position = $position + (Gamepad::leftX() * $speed * $delta);

    if (Gamepad::dpadLeft()) {
        $position = $position - ($speed * $delta);
    }

    if (Gamepad::dpadRight()) {
        $position = $position + ($speed * $delta);
    }
});

$game->onDraw(function (Canvas $canvas) use (&$position): void {
    $canvas->clear(new Color(0.04, 0.05, 0.08, 1.0));

    $status = 'Manette : non connectée';

    if (Gamepad::connected()) {
        $status = 'Manette : ' . Gamepad::name();
    }

    $canvas->text($status, 24.0, 40.0, 18.0, Color::white());
    $canvas->text(
        'Stick gauche / D-pad pour déplacer',
        24.0,
        72.0,
        16.0,
        new Color(0.6, 0.8, 1.0, 1.0)
    );

    $color = new Color(0.2, 0.7, 1.0, 1.0);

    if (Gamepad::south()) {
        $color = new Color(0.2, 1.0, 0.4, 1.0);
    }

    $canvas->circle($position, 300.0, 40.0, $color, true);
});

$game->run();
