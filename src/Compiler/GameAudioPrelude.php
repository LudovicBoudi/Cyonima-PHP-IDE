<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude audio du jeu : façade de `Cyonima\Game\Audio` sur miniaudio.
 */
final class GameAudioPrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Game;

        final class Audio
        {
            public static function init(): bool
            {
                return audio_init();
            }

            public static function play(string $path, float $volume): int
            {
                return audio_play($path, $volume, false, false);
            }

            public static function loop(string $path, float $volume): int
            {
                return audio_play($path, $volume, true, false);
            }

            public static function music(string $path, float $volume): int
            {
                return audio_play($path, $volume, true, true);
            }

            public static function stop(int $handle): void
            {
                audio_stop($handle);
            }

            public static function pause(int $handle): void
            {
                audio_pause($handle);
            }

            public static function resume(int $handle): void
            {
                audio_resume($handle);
            }

            public static function setVolume(int $handle, float $volume): void
            {
                audio_set_volume($handle, $volume);
            }

            public static function setMasterVolume(float $volume): void
            {
                audio_set_master_volume($volume);
            }

            public static function isPlaying(int $handle): bool
            {
                return audio_is_playing($handle);
            }

            public static function shutdown(): void
            {
                audio_shutdown();
            }
        }
        PHP;
}
