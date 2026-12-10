<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use RuntimeException;

/**
 * Préférences globales de l’IDE.
 *
 * Fichier `$XDG_CONFIG_HOME/cyonima/preferences.json` (ou
 * `CYONIMA_CONFIG_DIR`). Les valeurs sont bornées à la lecture comme à
 * l’écriture ; un fichier corrompu retombe silencieusement sur les défauts.
 */
final class Preferences
{
    public const FILE = 'preferences.json';

    public const DEFAULTS = [
        'editorTabWidth' => 4,
        'autosave' => true,
        'autosaveInterval' => 3,
        'restoreSession' => true,
        'recoveryNotice' => true,
        'recentProjectsLimit' => 15,
        'formatOnSave' => false,
        'lintOnSave' => false,
    ];

    /** @var array<string, int|bool> */
    private array $values;

    private string $file;

    public function __construct(?string $file = null)
    {
        $this->file = $file ?? Config::file(self::FILE);
        $this->values = self::DEFAULTS;
    }

    public static function load(?string $file = null): self
    {
        $preferences = new self($file);
        $path = $preferences->path();

        if (!is_file($path) || !is_readable($path)) {
            return $preferences;
        }

        $json = @file_get_contents($path);

        if ($json === false) {
            return $preferences;
        }

        $data = json_decode($json, true);
        $preferences->values = self::sanitize(is_array($data) ? $data : []);

        return $preferences;
    }

    public function path(): string
    {
        return $this->file;
    }

    public function editorTabWidth(): int
    {
        return (int) $this->values['editorTabWidth'];
    }

    public function setEditorTabWidth(int $width): static
    {
        $this->values['editorTabWidth'] = max(2, min(8, $width));
        return $this;
    }

    public function autosaveEnabled(): bool
    {
        return (bool) $this->values['autosave'];
    }

    public function setAutosaveEnabled(bool $enabled): static
    {
        $this->values['autosave'] = $enabled;
        return $this;
    }

    public function autosaveInterval(): int
    {
        return (int) $this->values['autosaveInterval'];
    }

    public function setAutosaveInterval(int $seconds): static
    {
        $this->values['autosaveInterval'] = max(2, min(60, $seconds));
        return $this;
    }

    public function restoreSession(): bool
    {
        return (bool) $this->values['restoreSession'];
    }

    public function setRestoreSession(bool $enabled): static
    {
        $this->values['restoreSession'] = $enabled;
        return $this;
    }

    public function recoveryNotice(): bool
    {
        return (bool) $this->values['recoveryNotice'];
    }

    public function setRecoveryNotice(bool $enabled): static
    {
        $this->values['recoveryNotice'] = $enabled;
        return $this;
    }

    public function formatOnSave(): bool
    {
        return (bool) $this->values['formatOnSave'];
    }

    public function setFormatOnSave(bool $enabled): static
    {
        $this->values['formatOnSave'] = $enabled;
        return $this;
    }

    public function lintOnSave(): bool
    {
        return (bool) $this->values['lintOnSave'];
    }

    public function setLintOnSave(bool $enabled): static
    {
        $this->values['lintOnSave'] = $enabled;
        return $this;
    }

    public function recentProjectsLimit(): int
    {
        return (int) $this->values['recentProjectsLimit'];
    }

    public function setRecentProjectsLimit(int $limit): static
    {
        $this->values['recentProjectsLimit'] = max(5, min(50, $limit));
        return $this;
    }

    /** @return array<string, int|bool> */
    public function toArray(): array
    {
        return $this->values;
    }

    public function reset(): static
    {
        $this->values = self::DEFAULTS;
        return $this;
    }

    /** @return array{ok: bool, message: string} */
    public function save(): array
    {
        $directory = dirname($this->file);

        if (!is_dir($directory)
            && !mkdir($directory, 0775, true)
            && !is_dir($directory)
        ) {
            throw new RuntimeException('Dossier de préférences inaccessible : ' . $directory);
        }

        $json = json_encode(
            $this->values,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($json === false) {
            return ['ok' => false, 'message' => 'Encodage des préférences impossible'];
        }

        $temporary = $this->file . '.tmp.' . getmypid();

        if (file_put_contents($temporary, $json . "\n") === false) {
            return ['ok' => false, 'message' => 'Écriture des préférences impossible'];
        }

        if (!@rename($temporary, $this->file)) {
            @unlink($temporary);
            return ['ok' => false, 'message' => 'Renommage des préférences impossible'];
        }

        return ['ok' => true, 'message' => 'Préférences enregistrées'];
    }

    /** @param array<string, mixed> $data */
    /** @return array<string, int|bool> */
    private static function sanitize(array $data): array
    {
        $values = self::DEFAULTS;

        if (isset($data['editorTabWidth'])) {
            $values['editorTabWidth'] = max(2, min(8, (int) $data['editorTabWidth']));
        }

        if (array_key_exists('autosave', $data)) {
            $values['autosave'] = (bool) $data['autosave'];
        }

        if (isset($data['autosaveInterval'])) {
            $values['autosaveInterval'] = max(2, min(60, (int) $data['autosaveInterval']));
        }

        if (array_key_exists('restoreSession', $data)) {
            $values['restoreSession'] = (bool) $data['restoreSession'];
        }

        if (array_key_exists('recoveryNotice', $data)) {
            $values['recoveryNotice'] = (bool) $data['recoveryNotice'];
        }

        if (array_key_exists('formatOnSave', $data)) {
            $values['formatOnSave'] = (bool) $data['formatOnSave'];
        }

        if (array_key_exists('lintOnSave', $data)) {
            $values['lintOnSave'] = (bool) $data['lintOnSave'];
        }

        if (isset($data['recentProjectsLimit'])) {
            $values['recentProjectsLimit'] = max(5, min(50, (int) $data['recentProjectsLimit']));
        }

        return $values;
    }
}
