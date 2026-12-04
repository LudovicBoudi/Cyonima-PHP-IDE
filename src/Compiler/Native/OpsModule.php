<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Native;

/**
 * Primitives système pour la couche Ops : échappement shell, base64 et jetons.
 *
 * Aucune dépendance externe : ces helpers servent à construire des commandes
 * distantes sûres et à écrire des fichiers via base64.
 */
final class OpsModule implements NativeModule
{
    public function name(): string
    {
        return 'ops';
    }

    public function functions(): array
    {
        return [
            'shell_escape' => new NativeFunction(
                'shell_escape',
                ['value' => 'string'],
                'string',
            ),
            'base64_encode' => new NativeFunction(
                'base64_encode',
                ['value' => 'string'],
                'string',
            ),
            'ops_token' => new NativeFunction('ops_token', [], 'string'),
            'strtolower' => new NativeFunction(
                'strtolower',
                ['value' => 'string'],
                'string',
            ),
            'powershell_escape' => new NativeFunction(
                'powershell_escape',
                ['value' => 'string'],
                'string',
            ),
        ];
    }

    public function includes(): array
    {
        return ['#include <unistd.h>'];
    }

    public function source(): string
    {
        return <<<'C'
            static const char cy_ops_base64_alphabet[] =
                "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";

            static char *fn_shell_escape(const char *value)
            {
                if (value == NULL) {
                    return (char *) cy_strdup("''");
                }

                size_t length = strlen(value);
                size_t size = 3;

                for (size_t index = 0; index < length; index++) {
                    size += value[index] == '\'' ? 4 : 1;
                }

                char *buffer = (char *) malloc(size);

                if (buffer == NULL) {
                    return (char *) cy_strdup("''");
                }

                size_t offset = 0;
                buffer[offset++] = '\'';

                for (size_t index = 0; index < length; index++) {
                    if (value[index] == '\'') {
                        buffer[offset++] = '\'';
                        buffer[offset++] = '\\';
                        buffer[offset++] = '\'';
                        buffer[offset++] = '\'';
                    } else {
                        buffer[offset++] = value[index];
                    }
                }

                buffer[offset++] = '\'';
                buffer[offset] = '\0';

                char *result = (char *) cy_strdup(buffer);
                free(buffer);

                return result;
            }

            static char *fn_base64_encode(const char *value)
            {
                if (value == NULL) {
                    return (char *) cy_strdup("");
                }

                size_t length = strlen(value);
                size_t outputLength = ((length + 2) / 3) * 4;
                char *buffer = (char *) malloc(outputLength + 1);

                if (buffer == NULL) {
                    return (char *) cy_strdup("");
                }

                size_t input = 0;
                size_t output = 0;

                while (input < length) {
                    unsigned int first = input < length ? (unsigned char) value[input++] : 0;
                    unsigned int second = input < length ? (unsigned char) value[input++] : 0;
                    unsigned int third = input < length ? (unsigned char) value[input++] : 0;

                    buffer[output++] = cy_ops_base64_alphabet[(first >> 2) & 0x3F];
                    buffer[output++] = cy_ops_base64_alphabet[
                        ((first & 0x03) << 4) | ((second >> 4) & 0x0F)
                    ];
                    buffer[output++] = cy_ops_base64_alphabet[
                        ((second & 0x0F) << 2) | ((third >> 6) & 0x03)
                    ];
                    buffer[output++] = cy_ops_base64_alphabet[third & 0x3F];
                }

                size_t remainder = length % 3;

                if (remainder == 1) {
                    buffer[outputLength - 2] = '=';
                    buffer[outputLength - 1] = '=';
                } else if (remainder == 2) {
                    buffer[outputLength - 1] = '=';
                }

                buffer[outputLength] = '\0';

                char *result = (char *) cy_strdup(buffer);
                free(buffer);

                return result;
            }

            static char *fn_ops_token(void)
            {
                static unsigned long counter = 0;
                counter++;

                char buffer[64];
                snprintf(buffer, sizeof buffer, "%ld-%lu", (long) getpid(), counter);

                return (char *) cy_strdup(buffer);
            }

            static char *fn_strtolower(const char *value)
            {
                if (value == NULL) {
                    return (char *) cy_strdup("");
                }

                size_t length = strlen(value);
                char *buffer = (char *) malloc(length + 1);

                if (buffer == NULL) {
                    return (char *) cy_strdup("");
                }

                for (size_t index = 0; index < length; index++) {
                    char character = value[index];

                    if (character >= 'A' && character <= 'Z') {
                        character = (char) (character - 'A' + 'a');
                    }

                    buffer[index] = character;
                }

                buffer[length] = '\0';

                char *result = (char *) cy_strdup(buffer);
                free(buffer);

                return result;
            }

            static char *fn_powershell_escape(const char *value)
            {
                if (value == NULL) {
                    return (char *) cy_strdup("''");
                }

                size_t length = strlen(value);
                size_t size = 3;

                for (size_t index = 0; index < length; index++) {
                    size += value[index] == '\'' ? 2 : 1;
                }

                char *buffer = (char *) malloc(size);

                if (buffer == NULL) {
                    return (char *) cy_strdup("''");
                }

                size_t offset = 0;
                buffer[offset++] = '\'';

                for (size_t index = 0; index < length; index++) {
                    if (value[index] == '\'') {
                        buffer[offset++] = '\'';
                        buffer[offset++] = '\'';
                    } else {
                        buffer[offset++] = value[index];
                    }
                }

                buffer[offset++] = '\'';
                buffer[offset] = '\0';

                char *result = (char *) cy_strdup(buffer);
                free(buffer);

                return result;
            }
            C;
    }

    public function pkgConfig(): ?string
    {
        return null;
    }

    public function linkFlags(): string
    {
        return '';
    }

    public function flatpakLibraries(): array
    {
        return [];
    }
}
