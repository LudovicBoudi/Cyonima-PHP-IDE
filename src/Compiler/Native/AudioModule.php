<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Native;

/**
 * Module audio natif basé sur miniaudio.
 *
 * Lecture WAV/MP3/FLAC, effets courts décodés et musiques en streaming.
 * Les handles sont des entiers 1..N ; 0 signale un échec.
 */
final class AudioModule implements NativeModule
{
    public function name(): string
    {
        return 'audio';
    }

    public function functions(): array
    {
        return [
            'audio_init' => new NativeFunction('audio_init', [], 'bool'),
            'audio_shutdown' => new NativeFunction('audio_shutdown', [], 'void'),
            'audio_play' => new NativeFunction(
                'audio_play',
                [
                    'path' => 'string',
                    'volume' => 'float',
                    'loop' => 'bool',
                    'stream' => 'bool',
                ],
                'int',
            ),
            'audio_stop' => new NativeFunction('audio_stop', ['handle' => 'int'], 'void'),
            'audio_pause' => new NativeFunction('audio_pause', ['handle' => 'int'], 'void'),
            'audio_resume' => new NativeFunction('audio_resume', ['handle' => 'int'], 'void'),
            'audio_set_volume' => new NativeFunction(
                'audio_set_volume',
                ['handle' => 'int', 'volume' => 'float'],
                'void',
            ),
            'audio_set_master_volume' => new NativeFunction(
                'audio_set_master_volume',
                ['volume' => 'float'],
                'void',
            ),
            'audio_is_playing' => new NativeFunction(
                'audio_is_playing',
                ['handle' => 'int'],
                'bool',
            ),
        ];
    }

    public function includes(): array
    {
        return [
            '#define MINIAUDIO_IMPLEMENTATION',
            '#include "miniaudio.h"',
        ];
    }

    public function source(): string
    {
        return <<<'C'
            #define CY_AUDIO_MAX_SOUNDS 32

            typedef struct {
                ma_sound sound;
                bool active;
            } CyAudioSlot;

            static ma_engine cy_audio_engine;
            static bool cy_audio_ready = false;
            static CyAudioSlot cy_audio_slots[CY_AUDIO_MAX_SOUNDS];

            static void cy_audio_cleanup_slot(cy_int index)
            {
                if (index < 0 || index >= CY_AUDIO_MAX_SOUNDS) {
                    return;
                }

                if (cy_audio_slots[index].active) {
                    ma_sound_uninit(&cy_audio_slots[index].sound);
                    cy_audio_slots[index].active = false;
                }
            }

            static void cy_audio_shutdown(void)
            {
                for (cy_int index = 0; index < CY_AUDIO_MAX_SOUNDS; index++) {
                    cy_audio_cleanup_slot(index);
                }

                if (cy_audio_ready) {
                    ma_engine_uninit(&cy_audio_engine);
                    cy_audio_ready = false;
                }
            }

            static bool cy_audio_ensure(void)
            {
                if (cy_audio_ready) {
                    return true;
                }

                if (ma_engine_init(NULL, &cy_audio_engine) != MA_SUCCESS) {
                    return false;
                }

                cy_audio_ready = true;
                atexit(cy_audio_shutdown);

                return true;
            }

            static cy_int cy_audio_find_slot(void)
            {
                for (cy_int index = 0; index < CY_AUDIO_MAX_SOUNDS; index++) {
                    if (!cy_audio_slots[index].active) {
                        return index;
                    }

                    if (ma_sound_at_end(&cy_audio_slots[index].sound)) {
                        cy_audio_cleanup_slot(index);
                        return index;
                    }
                }

                return -1;
            }

            static bool fn_audio_init(void)
            {
                return cy_audio_ensure();
            }

            static void fn_audio_shutdown(void)
            {
                cy_audio_shutdown();
            }

            static cy_int fn_audio_play(
                const char *path,
                cy_float volume,
                bool loop,
                bool stream
            ) {
                if (path == NULL || path[0] == '\0' || !cy_audio_ensure()) {
                    return 0;
                }

                cy_int index = cy_audio_find_slot();

                if (index < 0) {
                    return 0;
                }

                ma_uint32 flags = stream
                    ? MA_SOUND_FLAG_STREAM
                    : MA_SOUND_FLAG_DECODE;

                if (ma_sound_init_from_file(
                    &cy_audio_engine,
                    path,
                    flags,
                    NULL,
                    NULL,
                    &cy_audio_slots[index].sound
                ) != MA_SUCCESS) {
                    return 0;
                }

                cy_audio_slots[index].active = true;
                ma_sound_set_volume(&cy_audio_slots[index].sound, (float) volume);
                ma_sound_set_looping(
                    &cy_audio_slots[index].sound,
                    loop ? MA_TRUE : MA_FALSE
                );

                if (ma_sound_start(&cy_audio_slots[index].sound) != MA_SUCCESS) {
                    cy_audio_cleanup_slot(index);
                    return 0;
                }

                return index + 1;
            }

            static void fn_audio_stop(cy_int handle)
            {
                cy_audio_cleanup_slot(handle - 1);
            }

            static void fn_audio_pause(cy_int handle)
            {
                cy_int index = handle - 1;

                if (index < 0 || index >= CY_AUDIO_MAX_SOUNDS) {
                    return;
                }

                if (cy_audio_slots[index].active) {
                    ma_sound_stop(&cy_audio_slots[index].sound);
                }
            }

            static void fn_audio_resume(cy_int handle)
            {
                cy_int index = handle - 1;

                if (index < 0 || index >= CY_AUDIO_MAX_SOUNDS) {
                    return;
                }

                if (cy_audio_slots[index].active) {
                    ma_sound_start(&cy_audio_slots[index].sound);
                }
            }

            static void fn_audio_set_volume(cy_int handle, cy_float volume)
            {
                cy_int index = handle - 1;

                if (index < 0 || index >= CY_AUDIO_MAX_SOUNDS) {
                    return;
                }

                if (cy_audio_slots[index].active) {
                    ma_sound_set_volume(&cy_audio_slots[index].sound, (float) volume);
                }
            }

            static void fn_audio_set_master_volume(cy_float volume)
            {
                if (cy_audio_ensure()) {
                    ma_engine_set_volume(&cy_audio_engine, (float) volume);
                }
            }

            static bool fn_audio_is_playing(cy_int handle)
            {
                cy_int index = handle - 1;

                if (index < 0 || index >= CY_AUDIO_MAX_SOUNDS) {
                    return false;
                }

                if (!cy_audio_slots[index].active) {
                    return false;
                }

                if (ma_sound_at_end(&cy_audio_slots[index].sound)) {
                    cy_audio_cleanup_slot(index);
                    return false;
                }

                return ma_sound_is_playing(&cy_audio_slots[index].sound) == MA_TRUE;
            }
            C;
    }

    public function pkgConfig(): ?string
    {
        return null;
    }

    public function linkFlags(): string
    {
        return '-lpthread -ldl';
    }

    public function flatpakLibraries(): array
    {
        return [];
    }
}
