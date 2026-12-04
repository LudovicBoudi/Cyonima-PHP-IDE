<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude de dates financières : calendrier civil, jours ouvrés, bases de
 * décompte et échéanciers.
 *
 * Les dates sont des dates civiles pures (année, mois, jour), sans fuseau
 * horaire. Les calculs de jours utilisent le numéro de jour depuis
 * 1970-01-01, ce qui rend les écarts exacts et indépendants de la locale.
 */
final class DatePrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Math;

        use RuntimeException;

        final class FinancialDate
        {
            private int $year;
            private int $month;
            private int $day;

            public function __construct(int $year, int $month, int $day)
            {
                if ($year < 1 || $year > 9999) {
                    throw new RuntimeException('année hors limites : ' . strval($year));
                }

                if ($month < 1 || $month > 12) {
                    throw new RuntimeException('mois invalide : ' . strval($month));
                }

                if ($day < 1 || $day > self::daysInMonth($year, $month)) {
                    throw new RuntimeException('jour invalide : ' . strval($day));
                }

                $this->year = $year;
                $this->month = $month;
                $this->day = $day;
            }

            public static function fromString(string $value): FinancialDate
            {
                if (strlen($value) !== 10) {
                    throw new RuntimeException('date invalide : ' . $value);
                }

                if (substr_len($value, 4, 1) !== '-' || substr_len($value, 7, 1) !== '-') {
                    throw new RuntimeException('date invalide : ' . $value);
                }

                $digits = substr_len($value, 0, 4)
                    . substr_len($value, 5, 2)
                    . substr_len($value, 8, 2);

                for ($index = 0; $index < strlen($digits); $index = $index + 1) {
                    if (!str_contains('0123456789', substr_len($digits, $index, 1))) {
                        throw new RuntimeException('date invalide : ' . $value);
                    }
                }

                return new FinancialDate(
                    intval(substr_len($value, 0, 4)),
                    intval(substr_len($value, 5, 2)),
                    intval(substr_len($value, 8, 2))
                );
            }

            public static function fromEpochDay(int $epochDay): FinancialDate
            {
                $z = $epochDay + 719468;
                $era = intdiv($z, 146097);

                if ($z < 0 && $z % 146097 !== 0) {
                    $era = $era - 1;
                }

                $dayOfEra = $z - $era * 146097;
                $yearOfEra = intdiv(
                    $dayOfEra
                        - intdiv($dayOfEra, 1460)
                        + intdiv($dayOfEra, 36524)
                        - intdiv($dayOfEra, 146096),
                    365
                );
                $year = $yearOfEra + $era * 400;
                $dayOfYear = $dayOfEra
                    - (365 * $yearOfEra + intdiv($yearOfEra, 4) - intdiv($yearOfEra, 100));
                $monthIndex = intdiv(5 * $dayOfYear + 2, 153);
                $day = $dayOfYear - intdiv(153 * $monthIndex + 2, 5) + 1;
                $month = $monthIndex + 3;

                if ($monthIndex >= 10) {
                    $month = $monthIndex - 9;
                }

                if ($month <= 2) {
                    $year = $year + 1;
                }

                return new FinancialDate($year, $month, $day);
            }

            public static function isLeapYear(int $year): bool
            {
                if ($year % 400 === 0) {
                    return true;
                }

                if ($year % 100 === 0) {
                    return false;
                }

                return $year % 4 === 0;
            }

            public static function daysInMonth(int $year, int $month): int
            {
                if ($month === 2) {
                    if (self::isLeapYear($year)) {
                        return 29;
                    }

                    return 28;
                }

                if ($month === 4 || $month === 6 || $month === 9 || $month === 11) {
                    return 30;
                }

                return 31;
            }

            public function year(): int
            {
                return $this->year;
            }

            public function month(): int
            {
                return $this->month;
            }

            public function day(): int
            {
                return $this->day;
            }

            public function toEpochDay(): int
            {
                $year = $this->year;
                $month = $this->month;

                if ($month <= 2) {
                    $year = $year - 1;
                }

                $era = intdiv($year, 400);
                $yearOfEra = $year - $era * 400;
                $monthIndex = $month + 9;

                if ($month > 2) {
                    $monthIndex = $month - 3;
                }

                $dayOfYear = intdiv(153 * $monthIndex + 2, 5) + $this->day - 1;
                $dayOfEra = $yearOfEra * 365
                    + intdiv($yearOfEra, 4)
                    - intdiv($yearOfEra, 100)
                    + $dayOfYear;

                return $era * 146097 + $dayOfEra - 719468;
            }

            public function addDays(int $days): FinancialDate
            {
                return self::fromEpochDay($this->toEpochDay() + $days);
            }

            public function addMonths(int $months): FinancialDate
            {
                $total = $this->year * 12 + ($this->month - 1) + $months;
                $year = intdiv($total, 12);
                $monthIndex = $total % 12;

                if ($monthIndex < 0) {
                    $monthIndex = $monthIndex + 12;
                    $year = $year - 1;
                }

                $month = $monthIndex + 1;
                $day = $this->day;
                $lastDay = self::daysInMonth($year, $month);

                if ($day > $lastDay) {
                    $day = $lastDay;
                }

                return new FinancialDate($year, $month, $day);
            }

            public function addYears(int $years): FinancialDate
            {
                return $this->addMonths($years * 12);
            }

            public function daysBetween(FinancialDate $other): int
            {
                return $other->toEpochDay() - $this->toEpochDay();
            }

            public function dayOfWeek(): int
            {
                $value = ($this->toEpochDay() + 3) % 7;

                if ($value < 0) {
                    $value = $value + 7;
                }

                return $value + 1;
            }

            public function isWeekend(): bool
            {
                return $this->dayOfWeek() >= 6;
            }

            public function isBusinessDay(): bool
            {
                return !$this->isWeekend();
            }

            /** @param array<FinancialDate> $holidays */
            public function isBusinessDayWith(array $holidays): bool
            {
                if ($this->isWeekend()) {
                    return false;
                }

                for ($index = 0; $index < count($holidays); $index = $index + 1) {
                    $holiday = $holidays[$index];

                    if ($holiday->equals($this)) {
                        return false;
                    }
                }

                return true;
            }

            public function compare(FinancialDate $other): int
            {
                if ($this->toEpochDay() < $other->toEpochDay()) {
                    return -1;
                }

                if ($this->toEpochDay() > $other->toEpochDay()) {
                    return 1;
                }

                return 0;
            }

            public function equals(FinancialDate $other): bool
            {
                return $this->year === $other->year
                    && $this->month === $other->month
                    && $this->day === $other->day;
            }

            public function isBefore(FinancialDate $other): bool
            {
                return $this->compare($other) < 0;
            }

            public function isAfter(FinancialDate $other): bool
            {
                return $this->compare($other) > 0;
            }

            public function toString(): string
            {
                return self::pad4($this->year)
                    . '-'
                    . self::pad2($this->month)
                    . '-'
                    . self::pad2($this->day);
            }

            private static function pad2(int $value): string
            {
                if ($value < 10) {
                    return '0' . strval($value);
                }

                return strval($value);
            }

            private static function pad4(int $value): string
            {
                $text = strval($value);

                while (strlen($text) < 4) {
                    $text = '0' . $text;
                }

                return $text;
            }
        }

        final class BusinessCalendar
        {
            /** @var array<FinancialDate> */
            private array $holidays;

            /** @param array<FinancialDate> $holidays */
            public function __construct(array $holidays)
            {
                $this->holidays = $holidays;
            }

            public static function empty(): BusinessCalendar
            {
                return new BusinessCalendar([]);
            }

            /** @return array<FinancialDate> */
            public function holidays(): array
            {
                return $this->holidays;
            }

            public function isHoliday(FinancialDate $date): bool
            {
                $holidays = $this->holidays;

                for ($index = 0; $index < count($holidays); $index = $index + 1) {
                    $holiday = $holidays[$index];

                    if ($holiday->equals($date)) {
                        return true;
                    }
                }

                return false;
            }

            public function isBusinessDay(FinancialDate $date): bool
            {
                return !$date->isWeekend() && !$this->isHoliday($date);
            }

            public function nextBusinessDay(FinancialDate $date): FinancialDate
            {
                $current = $date;

                while (!$this->isBusinessDay($current)) {
                    $current = $current->addDays(1);
                }

                return $current;
            }

            public function previousBusinessDay(FinancialDate $date): FinancialDate
            {
                $current = $date;

                while (!$this->isBusinessDay($current)) {
                    $current = $current->addDays(-1);
                }

                return $current;
            }

            public function addBusinessDays(FinancialDate $date, int $days): FinancialDate
            {
                if ($days === 0) {
                    return $date;
                }

                $step = 1;
                $remaining = $days;

                if ($remaining < 0) {
                    $step = -1;
                    $remaining = -$remaining;
                }

                $current = $date;

                while ($remaining > 0) {
                    $current = $current->addDays($step);

                    if ($this->isBusinessDay($current)) {
                        $remaining = $remaining - 1;
                    }
                }

                return $current;
            }

            public function businessDaysBetween(
                FinancialDate $start,
                FinancialDate $end
            ): int {
                $count = 0;
                $current = $start;

                while ($current->toEpochDay() < $end->toEpochDay()) {
                    if ($this->isBusinessDay($current)) {
                        $count = $count + 1;
                    }

                    $current = $current->addDays(1);
                }

                return $count;
            }
        }

        final class DayCount
        {
            public static function thirty360US(
                FinancialDate $start,
                FinancialDate $end
            ): float {
                $day1 = $start->day();
                $day2 = $end->day();

                if ($day1 === 31) {
                    $day1 = 30;
                }

                if ($day2 === 31 && $day1 === 30) {
                    $day2 = 30;
                }

                $days = ($end->year() - $start->year()) * 360
                    + ($end->month() - $start->month()) * 30
                    + ($day2 - $day1);

                return floatval($days) / 360.0;
            }

            public static function thirty360European(
                FinancialDate $start,
                FinancialDate $end
            ): float {
                $day1 = $start->day();
                $day2 = $end->day();

                if ($day1 > 30) {
                    $day1 = 30;
                }

                if ($day2 > 30) {
                    $day2 = 30;
                }

                $days = ($end->year() - $start->year()) * 360
                    + ($end->month() - $start->month()) * 30
                    + ($day2 - $day1);

                return floatval($days) / 360.0;
            }

            public static function actual365(
                FinancialDate $start,
                FinancialDate $end
            ): float {
                return floatval($start->daysBetween($end)) / 365.0;
            }

            public static function actual360(
                FinancialDate $start,
                FinancialDate $end
            ): float {
                return floatval($start->daysBetween($end)) / 360.0;
            }

            public static function yearFraction(
                string $basis,
                FinancialDate $start,
                FinancialDate $end
            ): float {
                if ($basis === '30/360') {
                    return self::thirty360US($start, $end);
                }

                if ($basis === '30E/360') {
                    return self::thirty360European($start, $end);
                }

                if ($basis === 'ACT/365') {
                    return self::actual365($start, $end);
                }

                if ($basis === 'ACT/360') {
                    return self::actual360($start, $end);
                }

                throw new RuntimeException('base de décompte inconnue : ' . $basis);
            }
        }

        final class LoanPayment
        {
            private FinancialDate $date;
            private Money $payment;
            private Money $interest;
            private Money $principal;
            private Money $balance;

            public function __construct(
                FinancialDate $date,
                Money $payment,
                Money $interest,
                Money $principal,
                Money $balance
            ) {
                $this->date = $date;
                $this->payment = $payment;
                $this->interest = $interest;
                $this->principal = $principal;
                $this->balance = $balance;
            }

            public function date(): FinancialDate
            {
                return $this->date;
            }

            public function payment(): Money
            {
                return $this->payment;
            }

            public function interest(): Money
            {
                return $this->interest;
            }

            public function principal(): Money
            {
                return $this->principal;
            }

            public function balance(): Money
            {
                return $this->balance;
            }
        }

        final class Schedule
        {
            /** @return array<FinancialDate> */
            public static function dates(
                FinancialDate $start,
                int $count,
                int $monthsStep
            ): array {
                if ($count < 0) {
                    throw new RuntimeException('le nombre de périodes doit être positif');
                }

                if ($monthsStep <= 0) {
                    throw new RuntimeException('le pas mensuel doit être positif');
                }

                /** @var array<FinancialDate> $dates */
                $dates = [];

                for ($index = 0; $index <= $count; $index = $index + 1) {
                    $dates[] = $start->addMonths($index * $monthsStep);
                }

                return $dates;
            }

            /** @return array<FinancialDate> */
            public static function monthly(FinancialDate $start, int $count): array
            {
                return self::dates($start, $count, 1);
            }

            /** @return array<FinancialDate> */
            public static function quarterly(FinancialDate $start, int $count): array
            {
                return self::dates($start, $count, 3);
            }

            /** @return array<FinancialDate> */
            public static function semiannual(FinancialDate $start, int $count): array
            {
                return self::dates($start, $count, 6);
            }

            /** @return array<FinancialDate> */
            public static function annual(FinancialDate $start, int $count): array
            {
                return self::dates($start, $count, 12);
            }

            /** @return array<LoanPayment> */
            public static function loan(
                FinancialDate $start,
                int $periods,
                int $monthsStep,
                Money $payment,
                Money $principal,
                Decimal $periodRate
            ): array {
                if ($periods <= 0) {
                    throw new RuntimeException('le nombre de périodes doit être positif');
                }

                if ($principal->minorUnits() < 0) {
                    throw new RuntimeException('le capital doit être positif');
                }

                $dates = self::dates($start, $periods, $monthsStep);
                $balance = $principal;
                $zero = Money::of('0.00', $principal->currency(), $principal->scale());
                /** @var array<LoanPayment> $payments */
                $payments = [];

                $done = false;

                for ($index = 1; $index <= $periods && !$done; $index = $index + 1) {
                    $interest = $balance->multiply($periodRate, $principal->scale());
                    $principalPart = $payment->subtract($interest);
                    $paymentPart = $payment;
                    $balanceBefore = $balance;

                    if ($principalPart->isNegative()) {
                        throw new RuntimeException('paiement insuffisant pour couvrir les intérêts');
                    }

                    if ($balanceBefore->compare($principalPart) <= 0) {
                        $principalPart = $balanceBefore;
                        $paymentPart = $interest->add($principalPart);
                        $balance = $zero;
                        $done = true;
                    } else {
                        $balance = $balance->subtract($principalPart);

                        if ($index === $periods) {
                            $principalPart = $balanceBefore;
                            $paymentPart = $interest->add($principalPart);
                            $balance = $zero;
                            $done = true;
                        }
                    }

                    $payments[] = new LoanPayment(
                        $dates[$index],
                        $paymentPart,
                        $interest,
                        $principalPart,
                        $balance
                    );
                }

                return $payments;
            }
        }
        PHP;
}
