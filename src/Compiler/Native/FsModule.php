<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Native;

/**
 * Module système de fichiers minimal : listage, lecture et existence.
 *
 * Les chemins sont des chaînes UTF-8. `fs_list` retourne les noms d’entrée
 * triés par ordre alphabétique, sans `.` ni `..`. Une erreur d’accès produit
 * une liste vide ou une chaîne vide plutôt qu’un arrêt du programme.
 */
final class FsModule implements NativeModule
{
    public function name(): string
    {
        return 'fs';
    }

    public function functions(): array
    {
        return [
            'fs_list' => new NativeFunction(
                'fs_list',
                ['directory' => 'string'],
                'array<string>',
            ),
            'fs_read' => new NativeFunction(
                'fs_read',
                ['path' => 'string'],
                'string',
            ),
            'fs_exists' => new NativeFunction(
                'fs_exists',
                ['path' => 'string'],
                'bool',
            ),
        ];
    }

    public function includes(): array
    {
        return ['#include <dirent.h>', '#include <sys/stat.h>'];
    }

    public function source(): string
    {
        return <<<'C'
            static int fn_fs_compare_entries(const void *left, const void *right)
            {
                const char *a = *(const char * const *) left;
                const char *b = *(const char * const *) right;

                return strcmp(a, b);
            }

            static CyArray *fn_fs_list(const char *directory)
            {
                CyArray *result = cy_array_new();

                if (directory == NULL || *directory == '\0') {
                    return result;
                }

                DIR *dir = opendir(directory);

                if (dir == NULL) {
                    return result;
                }

                size_t count = 0;
                size_t capacity = 8;
                char **names = (char **) malloc(capacity * sizeof(char *));

                if (names == NULL) {
                    closedir(dir);
                    return result;
                }

                struct dirent *entry;

                while ((entry = readdir(dir)) != NULL) {
                    if (strcmp(entry->d_name, ".") == 0
                        || strcmp(entry->d_name, "..") == 0) {
                        continue;
                    }

                    if (count == capacity) {
                        capacity *= 2;
                        char **grown = (char **) realloc(
                            names,
                            capacity * sizeof(char *)
                        );

                        if (grown == NULL) {
                            break;
                        }

                        names = grown;
                    }

                    size_t length = strlen(entry->d_name);
                    char *copy = (char *) malloc(length + 1);

                    if (copy == NULL) {
                        break;
                    }

                    memcpy(copy, entry->d_name, length + 1);
                    names[count++] = copy;
                }

                closedir(dir);
                qsort(names, count, sizeof(char *), fn_fs_compare_entries);

                for (size_t index = 0; index < count; index++) {
                    cy_array_push_string(result, cy_strdup(names[index]));
                    free(names[index]);
                }

                free(names);

                return result;
            }

            static char *fn_fs_read(const char *path)
            {
                if (path == NULL || *path == '\0') {
                    return (char *) cy_strdup("");
                }

                FILE *file = fopen(path, "rb");

                if (file == NULL) {
                    return (char *) cy_strdup("");
                }

                size_t capacity = 1024;
                size_t length = 0;
                char *buffer = (char *) malloc(capacity);

                if (buffer == NULL) {
                    fclose(file);
                    return (char *) cy_strdup("");
                }

                size_t read;

                while ((read = fread(buffer + length, 1, capacity - length, file)) > 0) {
                    length += read;

                    if (length == capacity) {
                        capacity *= 2;
                        char *grown = (char *) realloc(buffer, capacity);

                        if (grown == NULL) {
                            free(buffer);
                            fclose(file);
                            return (char *) cy_strdup("");
                        }

                        buffer = grown;
                    }
                }

                fclose(file);
                buffer[length] = '\0';

                char *result = (char *) cy_strdup(buffer);
                free(buffer);

                return result;
            }

            static bool fn_fs_exists(const char *path)
            {
                struct stat info;

                return path != NULL && stat(path, &info) == 0;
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
