<?php

declare(strict_types=1);

/**
 * Montants exacts avec Decimal et Money.
 *
 *   bin/cyonima-compile --project=. --php=examples/native-decimal.php --emit=elf
 *   ./dist/native-decimal
 */

use Cyonima\Math\Decimal;
use Cyonima\Math\Money;

$unitPrice = Money::of('19.99', 'EUR', 2);
$total = $unitPrice->multiply(Decimal::fromInt(3), 2);

echo 'Prix unitaire : ', $unitPrice->format(), "\n";
echo 'Total         : ', $total->format(), "\n";

$discount = Decimal::fromString('0.15');
$reduced = $total->multiply(
    Decimal::fromInt(1)->subtract($discount),
    2
);

echo 'Remisé        : ', $reduced->format(), "\n";

$bill = Money::of('100.00', 'EUR', 2);
$shares = $bill->allocate([2, 1, 1]);

foreach ($shares as $share) {
    echo 'Part          : ', $share->format(), "\n";
}
