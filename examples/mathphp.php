<?php

declare(strict_types=1);

/**
 * MathPHP en mode interprété : statistiques, algèbre linéaire et finance.
 *
 *   composer install
 *   php examples/mathphp.php
 *
 * MathPHP n’est pas compilable par le pipeline natif ; ce fichier s’exécute
 * avec le PHP complet de l’IDE.
 */

require_once dirname(__DIR__) . '/autoload.php';

use MathPHP\Finance;
use MathPHP\LinearAlgebra\MatrixFactory;
use MathPHP\Statistics\Average;
use MathPHP\Statistics\Descriptive;

$data = [12.0, 15.0, 11.0, 18.0, 20.0, 14.0];

echo 'Moyenne        : ', Average::mean($data), "\n";
echo 'Médiane        : ', Average::median($data), "\n";
echo 'Écart-type     : ', Descriptive::standardDeviation($data), "\n";

$matrix = MatrixFactory::create([
    [1.0, 2.0],
    [3.0, 4.0],
]);

echo 'Déterminant    : ', $matrix->det(), "\n";
echo 'Trace          : ', $matrix->trace(), "\n";

$flows = [-1000.0, 500.0, 500.0, 500.0];

echo 'NPV            : ', Finance::npv(0.10, $flows), "\n";
echo 'IRR            : ', Finance::irr($flows), "\n";
