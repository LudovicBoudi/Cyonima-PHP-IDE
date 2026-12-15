<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Version unique de Cyonima-PHP-IDE.
 *
 * Source de vérité : fichier `VERSION` à la racine du runtime. Les paquets
 * (portable, AppImage, Flatpak) copient ce fichier. En cas d’absence, la
 * constante de repli garde l’application fonctionnelle.
 */
final class Version
{
    public const FALLBACK = '0.31.0';

    private static ?string $cached = null;

    public static function string(): string
    {
        if (self::$cached !== null) {
            return self::$cached;
        }

        $file = dirname(__DIR__, 2) . '/VERSION';
        $value = is_file($file) ? trim((string) file_get_contents($file)) : '';

        if ($value === '' || preg_match('/^[0-9A-Za-z._+-]+$/', $value) !== 1) {
            $value = self::FALLBACK;
        }

        return self::$cached = $value;
    }

    public static function label(): string
    {
        return 'Cyonima-PHP-IDE ' . self::string();
    }

    public static function reset(): void
    {
        self::$cached = null;
    }
}
