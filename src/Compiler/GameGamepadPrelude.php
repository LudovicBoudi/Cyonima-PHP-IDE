<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude manettes du jeu : façade de `Cyonima\Game\Gamepad` sur libmanette.
 */
final class GameGamepadPrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Game;

        final class Gamepad
        {
            public static function init(): bool
            {
                return gamepad_init();
            }

            public static function connected(): bool
            {
                return gamepad_connected();
            }

            public static function name(): string
            {
                return gamepad_name();
            }

            public static function button(int $button): bool
            {
                return gamepad_button_down($button);
            }

            public static function axis(int $axis): float
            {
                return gamepad_axis($axis);
            }

            public static function south(): bool
            {
                return gamepad_button_down(0);
            }

            public static function east(): bool
            {
                return gamepad_button_down(1);
            }

            public static function west(): bool
            {
                return gamepad_button_down(2);
            }

            public static function north(): bool
            {
                return gamepad_button_down(3);
            }

            public static function leftShoulder(): bool
            {
                return gamepad_button_down(4);
            }

            public static function rightShoulder(): bool
            {
                return gamepad_button_down(5);
            }

            public static function leftTriggerButton(): bool
            {
                return gamepad_button_down(6);
            }

            public static function rightTriggerButton(): bool
            {
                return gamepad_button_down(7);
            }

            public static function leftStick(): bool
            {
                return gamepad_button_down(8);
            }

            public static function rightStick(): bool
            {
                return gamepad_button_down(9);
            }

            public static function start(): bool
            {
                return gamepad_button_down(10);
            }

            public static function select(): bool
            {
                return gamepad_button_down(11);
            }

            public static function mode(): bool
            {
                return gamepad_button_down(12);
            }

            public static function dpadUp(): bool
            {
                return gamepad_button_down(13);
            }

            public static function dpadDown(): bool
            {
                return gamepad_button_down(14);
            }

            public static function dpadLeft(): bool
            {
                return gamepad_button_down(15);
            }

            public static function dpadRight(): bool
            {
                return gamepad_button_down(16);
            }

            public static function leftX(): float
            {
                return gamepad_axis(0);
            }

            public static function leftY(): float
            {
                return gamepad_axis(1);
            }

            public static function rightX(): float
            {
                return gamepad_axis(2);
            }

            public static function rightY(): float
            {
                return gamepad_axis(3);
            }

            public static function leftTrigger(): float
            {
                return gamepad_axis(4);
            }

            public static function rightTrigger(): float
            {
                return gamepad_axis(5);
            }

            public static function rumble(
                int $strong,
                int $weak,
                int $milliseconds
            ): bool {
                return gamepad_rumble($strong, $weak, $milliseconds);
            }
        }
        PHP;
}
