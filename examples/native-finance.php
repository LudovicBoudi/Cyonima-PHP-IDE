<?php

declare(strict_types=1);

/**
 * Calculs financiers natifs.
 *
 *   bin/cyonima-compile --project=. --php=examples/native-finance.php --emit=elf
 *   ./dist/native-finance
 */

use Cyonima\Math\Finance;

$loan = 265000.0;
$rate = 0.035 / 12.0;
$months = 360;

$payment = Finance::pmt($rate, $months, $loan);

echo 'Mensualité        : ', $payment, "\n";
echo 'Intérêts totaux   : ', Finance::totalInterest($rate, $months, $loan), "\n";
echo 'Premier intérêt   : ', Finance::ipmt($rate, 1, $months, $loan), "\n";
echo 'Premier principal : ', Finance::ppmt($rate, 1, $months, $loan), "\n";

$cashFlows = [-1000.0, 300.0, 400.0, 500.0];
$days = [0.0, 180.0, 365.0, 730.0];

echo 'NPV               : ', Finance::npv(0.10, $cashFlows), "\n";
echo 'IRR               : ', Finance::irr($cashFlows), "\n";
echo 'XIRR              : ', Finance::xirr($cashFlows, $days), "\n";
