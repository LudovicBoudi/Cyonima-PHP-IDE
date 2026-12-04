<?php

declare(strict_types=1);

/**
 * Jeu 2D natif avec audio (miniaudio).
 *
 *   bin/cyonima-compile --project=. --php=examples/native-game-audio.php --emit=elf
 *   ./dist/native-game-audio
 */

use Cyonima\Game\Audio;
use Cyonima\Game\Canvas;
use Cyonima\Game\Color;
use Cyonima\Game\Game;
use Cyonima\Game\Input;

$game = new Game('com.cyonima.game-audio', 'Cyonima Audio', 800, 600);
$handle = Audio::play('examples/assets/beep.wav', 0.6);

echo 'Audio : handle=', $handle, "\n";

$game->onUpdate(function (float $delta) use (&$handle): void {
    if (Input::mouseDown(1)) {
        $handle = Audio::play('examples/assets/beep.wav', 0.6);
    }
});

$game->onDraw(function (Canvas $canvas) use (&$handle): void {
    $canvas->clear(new Color(0.04, 0.05, 0.08, 1.0));
    $canvas->text('Clic pour jouer un son', 24.0, 40.0, 20.0, Color::white());
    $canvas->text(
        'Handle audio : ' . strval($handle),
        24.0,
        76.0,
        16.0,
        new Color(0.6, 0.8, 1.0, 1.0)
    );
    $canvas->circle(400.0, 300.0, 40.0, new Color(0.2, 0.7, 1.0, 1.0), true);
});

$game->run();
