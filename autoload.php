<?php

/**
 * Autoloader PSR-4 minimal — aucune dépendance externe.
 * Composer reste optionnel pour le développement.
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Cyonima\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

// Dépendances Composer optionnelles (MathPHP, etc.). Le cœur de Cyonima
// reste utilisable sans vendor/ ; les classes externes sont simplement
// indisponibles tant que `composer install` n’a pas été exécuté.
$vendorAutoload = __DIR__ . '/vendor/autoload.php';

if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}
