<?php

declare(strict_types=1);

/**
 * Dates financières, jours ouvrés, bases de décompte et échéancier.
 *
 *   bin/cyonima-compile --project=. --php=examples/native-dates.php --emit=elf
 *   ./dist/native-dates
 */

use Cyonima\Math\BusinessCalendar;
use Cyonima\Math\DayCount;
use Cyonima\Math\Decimal;
use Cyonima\Math\FinancialDate;
use Cyonima\Math\Money;
use Cyonima\Math\Schedule;

$start = FinancialDate::fromString('2024-01-31');

echo 'Échéances mensuelles :', "\n";

foreach (Schedule::monthly($start, 3) as $date) {
    echo '  ', $date->toString(), "\n";
}

$calendar = new BusinessCalendar([
    FinancialDate::fromString('2024-05-01'),
]);

echo 'Jours ouvrés mai 2024 : ', $calendar->businessDaysBetween(
    FinancialDate::fromString('2024-05-01'),
    FinancialDate::fromString('2024-06-01')
), "\n";

$end = FinancialDate::fromString('2024-07-31');

echo '30/360  : ', DayCount::thirty360US($start, $end), "\n";
echo 'ACT/365 : ', DayCount::actual365($start, $end), "\n";

$payments = Schedule::loan(
    $start,
    12,
    1,
    Money::of('88.85', 'EUR', 2),
    Money::of('1000.00', 'EUR', 2),
    Decimal::fromString('0.01')
);

echo 'Dernière échéance : ', $payments[11]->date()->toString(), "\n";
echo 'Solde final       : ', $payments[11]->balance()->format(), "\n";
