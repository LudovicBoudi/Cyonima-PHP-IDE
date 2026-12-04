<?php

declare(strict_types=1);

/**
 * Data science en mode interprété : Rubix ML + phibble/phplyr.
 *
 *   composer install
 *   php examples/datascience.php
 */

require_once dirname(__DIR__) . '/autoload.php';

use Phibble\DataFrame;
use function Phplyr\{mean, n, phplyr};
use Rubix\ML\Classifiers\KNearestNeighbors;
use Rubix\ML\Datasets\Labeled;

$frame = DataFrame::fromRows([
    ['species' => 'Adelie', 'mass' => 3700.0],
    ['species' => 'Adelie', 'mass' => 3800.0],
    ['species' => 'Gentoo', 'mass' => 5000.0],
    ['species' => 'Gentoo', 'mass' => 5100.0],
]);

echo $frame, "\n";

$summary = phplyr($frame)
    ->groupBy('species')
    ->summarize(total: n(), average: mean('mass'))
    ->get();

echo $summary, "\n";

$dataset = new Labeled(
    [[1.0, 2.0], [2.0, 3.0], [3.0, 4.0], [4.0, 5.0]],
    ['a', 'a', 'b', 'b'],
);
$estimator = new KNearestNeighbors(3);
$estimator->train($dataset);

echo 'Prédictions : ', implode(', ', $estimator->predict($dataset)), "\n";
