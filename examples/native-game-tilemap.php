<?php

declare(strict_types=1);

/**
 * Jeu 2D natif : tilemap, animation et collisions.
 *
 *   bin/cyonima-compile --project=. --php=examples/native-game-tilemap.php --emit=elf
 *   ./dist/native-game-tilemap
 */

use Cyonima\Game\AnimatedSprite;
use Cyonima\Game\Animation;
use Cyonima\Game\Canvas;
use Cyonima\Game\Color;
use Cyonima\Game\Game;
use Cyonima\Game\Input;
use Cyonima\Game\Rect;
use Cyonima\Game\Texture;
use Cyonima\Game\Tilemap;

$game = new Game('com.cyonima.game-tilemap', 'Cyonima Tilemap', 800, 600);
$tileset = new Texture('examples/assets/tileset.png');
$sheet = new Texture('examples/assets/spritesheet.png');

$rows = [
    '0000000000',
    '0111111110',
    '0100000010',
    '0100000010',
    '0100000010',
    '0100000010',
    '0111111110',
    '0000000000',
];

$map = Tilemap::fromRows($rows, 32, 32);
$animation = new Animation($sheet, 32, 32, 4, 0.12, true);
$animation->setOpacity(0.85);
$player = new AnimatedSprite($animation, 96.0, 96.0, 32.0, 32.0);
$solid = [1];
$speed = 120.0;

$game->onUpdate(function (float $delta) use (
    $player,
    $map,
    $solid,
    $speed
): void {
    $player->update($delta);
    $nextX = $player->position->x;
    $nextY = $player->position->y;

    if (Input::keyDown('Left')) {
        $nextX = $nextX - ($speed * $delta);
    }

    if (Input::keyDown('Right')) {
        $nextX = $nextX + ($speed * $delta);
    }

    if (Input::keyDown('Up')) {
        $nextY = $nextY - ($speed * $delta);
    }

    if (Input::keyDown('Down')) {
        $nextY = $nextY + ($speed * $delta);
    }

    $horizontal = new Rect($nextX, $player->position->y, $player->width, $player->height);

    if (!$map->rectCollides($horizontal, $solid, 1.0)) {
        $player->position->x = $nextX;
    }

    $vertical = new Rect($player->position->x, $nextY, $player->width, $player->height);

    if (!$map->rectCollides($vertical, $solid, 1.0)) {
        $player->position->y = $nextY;
    }
});

$game->onDraw(function (Canvas $canvas) use ($map, $tileset, $player): void {
    $canvas->clear(new Color(0.04, 0.05, 0.08, 1.0));
    $map->draw($canvas, $tileset, 2, 1.0);
    $player->draw($canvas);
    $canvas->text(
        'Tilemap + animation + collision',
        24.0,
        24.0,
        18.0,
        Color::white()
    );
});

$game->run();
