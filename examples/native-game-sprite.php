<?php

declare(strict_types=1);

/**
 * Jeu 2D natif avec sprite/texture PNG.
 *
 *   bin/cyonima-compile --project=. --php=examples/native-game-sprite.php --emit=elf
 *   ./dist/native-game-sprite
 */

use Cyonima\Game\Canvas;
use Cyonima\Game\Color;
use Cyonima\Game\Game;
use Cyonima\Game\Input;
use Cyonima\Game\Sprite;
use Cyonima\Game\Texture;
use Cyonima\Game\Tween;

$game = new Game('com.cyonima.game-sprite', 'Cyonima Sprite', 800, 600);
$texture = new Texture('examples/assets/sprite.png');
$sprite = new Sprite($texture, 368.0, 268.0, 64.0, 64.0);
$fade = Tween::opacity(1.0, 0.35, 1.2);
$speed = 240.0;

$game->onUpdate(function (float $delta) use ($sprite, $fade, $speed): void {
    $fade->update($delta);
    $sprite->setOpacity($fade->value());

    if ($fade->isComplete()) {
        $fade->reverse();
    }
    if (Input::keyDown('Left')) {
        $sprite->position->x = $sprite->position->x - $speed * $delta;
    }

    if (Input::keyDown('Right')) {
        $sprite->position->x = $sprite->position->x + $speed * $delta;
    }

    if (Input::keyDown('Up')) {
        $sprite->position->y = $sprite->position->y - $speed * $delta;
    }

    if (Input::keyDown('Down')) {
        $sprite->position->y = $sprite->position->y + $speed * $delta;
    }
});

$game->onDraw(function (Canvas $canvas) use ($sprite): void {
    $canvas->clear(new Color(0.04, 0.05, 0.08, 1.0));
    $sprite->draw($canvas);
    $canvas->text(
        'Texture ' . strval($sprite->texture->width())
            . 'x' . strval($sprite->texture->height()),
        20.0,
        30.0,
        16.0,
        Color::white()
    );
});

echo 'Texture : ', $texture->width(), 'x', $texture->height(), "\n";

$game->run();
