<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude de calculs financiers natifs.
 *
 * Les formules suivent celles des tableurs (PMT, FV, PV, NPER, NPV, IRR…),
 * avec des variantes simples et complètes car le sous-ensemble PHP ne
 * supporte pas les paramètres par défaut.
 */
final class FinancePrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Math;

        use RuntimeException;

        final class Finance
        {
            public static function pmt(
                float $rate,
                int $periods,
                float $presentValue
            ): float {
                return self::pmtFull($rate, $periods, $presentValue, 0.0, false);
            }

            public static function pmtFull(
                float $rate,
                int $periods,
                float $presentValue,
                float $futureValue,
                bool $beginning
            ): float {
                if ($periods <= 0) {
                    throw new RuntimeException('le nombre de périodes doit être positif');
                }

                if ($rate == 0.0) {
                    return -(($futureValue + $presentValue) / floatval($periods));
                }

                $when = self::when($beginning);
                $compound = pow(1.0 + $rate, floatval($periods));

                return -($futureValue + ($presentValue * $compound))
                    / (((1.0 + $rate * $when) / $rate) * ($compound - 1.0));
            }

            public static function fv(
                float $rate,
                int $periods,
                float $payment,
                float $presentValue
            ): float {
                return self::fvFull($rate, $periods, $payment, $presentValue, false);
            }

            public static function fvFull(
                float $rate,
                int $periods,
                float $payment,
                float $presentValue,
                bool $beginning
            ): float {
                if ($rate == 0.0) {
                    return -($presentValue + ($payment * floatval($periods)));
                }

                $when = self::when($beginning);
                $compound = pow(1.0 + $rate, floatval($periods));

                return -(($presentValue * $compound)
                    + (($payment * (1.0 + $rate * $when) * ($compound - 1.0)) / $rate));
            }

            public static function pv(
                float $rate,
                int $periods,
                float $payment,
                float $futureValue
            ): float {
                return self::pvFull($rate, $periods, $payment, $futureValue, false);
            }

            public static function pvFull(
                float $rate,
                int $periods,
                float $payment,
                float $futureValue,
                bool $beginning
            ): float {
                if ($rate == 0.0) {
                    return -$futureValue - ($payment * floatval($periods));
                }

                $when = self::when($beginning);
                $compound = pow(1.0 + $rate, floatval($periods));

                return (-$futureValue
                    - (($payment * (1.0 + $rate * $when) * ($compound - 1.0)) / $rate))
                    / $compound;
            }

            public static function nper(
                float $rate,
                float $payment,
                float $presentValue,
                float $futureValue
            ): float {
                return self::nperFull($rate, $payment, $presentValue, $futureValue, false);
            }

            public static function nperFull(
                float $rate,
                float $payment,
                float $presentValue,
                float $futureValue,
                bool $beginning
            ): float {
                if ($rate == 0.0) {
                    if ($payment == 0.0) {
                        throw new RuntimeException('le paiement doit être non nul');
                    }

                    return -(($presentValue + $futureValue) / $payment);
                }

                $when = self::when($beginning);
                $initial = $payment * (1.0 + $rate * $when);

                return log(($initial - $futureValue * $rate) / ($initial + $presentValue * $rate))
                    / log(1.0 + $rate);
            }

            public static function ipmt(
                float $rate,
                int $period,
                int $periods,
                float $presentValue
            ): float {
                return self::ipmtFull($rate, $period, $periods, $presentValue, 0.0, false);
            }

            public static function ipmtFull(
                float $rate,
                int $period,
                int $periods,
                float $presentValue,
                float $futureValue,
                bool $beginning
            ): float {
                if ($period < 1 || $period > $periods) {
                    throw new RuntimeException('période hors de l’annuité');
                }

                if ($rate == 0.0) {
                    return 0.0;
                }

                if ($beginning && $period == 1) {
                    return 0.0;
                }

                $payment = self::pmtFull($rate, $periods, $presentValue, $futureValue, $beginning);

                if ($beginning) {
                    return (self::fvFull($rate, $period - 2, $payment, $presentValue, $beginning)
                        - $payment) * $rate;
                }

                return self::fvFull($rate, $period - 1, $payment, $presentValue, $beginning)
                    * $rate;
            }

            public static function ppmt(
                float $rate,
                int $period,
                int $periods,
                float $presentValue
            ): float {
                return self::ppmtFull($rate, $period, $periods, $presentValue, 0.0, false);
            }

            public static function ppmtFull(
                float $rate,
                int $period,
                int $periods,
                float $presentValue,
                float $futureValue,
                bool $beginning
            ): float {
                return self::pmtFull($rate, $periods, $presentValue, $futureValue, $beginning)
                    - self::ipmtFull(
                        $rate,
                        $period,
                        $periods,
                        $presentValue,
                        $futureValue,
                        $beginning
                    );
            }

            public static function npv(float $rate, array<float> $values): float
            {
                $result = 0.0;

                for ($index = 0; $index < count($values); $index = $index + 1) {
                    $result = $result
                        + ($values[$index] / pow(1.0 + $rate, floatval($index)));
                }

                return $result;
            }

            public static function irr(array<float> $values): float
            {
                return self::irrWithGuess($values, 0.1);
            }

            public static function irrWithGuess(array<float> $values, float $initialGuess): float
            {
                if (count($values) < 2) {
                    throw new RuntimeException('IRR : au moins deux flux sont requis');
                }

                return self::solveNpv($values, $initialGuess);
            }

            public static function mirr(
                array<float> $values,
                float $financeRate,
                float $reinvestRate
            ): float {
                $count = count($values);

                if ($count < 2) {
                    throw new RuntimeException('MIRR : au moins deux flux sont requis');
                }

                $inflows = [];
                $outflows = [];
                $hasInflow = false;
                $hasOutflow = false;

                for ($index = 0; $index < $count; $index = $index + 1) {
                    if ($values[$index] >= 0.0) {
                        $inflows[] = $values[$index];
                        $outflows[] = 0.0;
                        $hasInflow = true;
                    } else {
                        $inflows[] = 0.0;
                        $outflows[] = $values[$index];
                        $hasOutflow = true;
                    }
                }

                if (!$hasInflow || !$hasOutflow) {
                    throw new RuntimeException('MIRR : flux entrants et sortants requis');
                }

                $root = $count - 1;
                $pvInflows = self::npv($reinvestRate, $inflows);
                $fvInflows = self::fvFull($reinvestRate, $root, 0.0, -$pvInflows, false);
                $pvOutflows = self::npv($financeRate, $outflows);

                return pow($fvInflows / -$pvOutflows, 1.0 / floatval($root)) - 1.0;
            }

            public static function xnpv(
                float $rate,
                array<float> $values,
                array<float> $days
            ): float {
                if (count($values) !== count($days)) {
                    throw new RuntimeException('XNPV : valeurs et dates de tailles différentes');
                }

                if (count($values) < 1) {
                    throw new RuntimeException('XNPV : au moins un flux est requis');
                }

                $base = $days[0];
                $result = 0.0;

                for ($index = 0; $index < count($values); $index = $index + 1) {
                    $offset = ($days[$index] - $base) / 365.0;
                    $result = $result + ($values[$index] / pow(1.0 + $rate, $offset));
                }

                return $result;
            }

            public static function xirr(array<float> $values, array<float> $days): float
            {
                return self::xirrWithGuess($values, $days, 0.1);
            }

            public static function xirrWithGuess(
                array<float> $values,
                array<float> $days,
                float $initialGuess
            ): float {
                if (count($values) !== count($days)) {
                    throw new RuntimeException('XIRR : valeurs et dates de tailles différentes');
                }

                if (count($values) < 2) {
                    throw new RuntimeException('XIRR : au moins deux flux sont requis');
                }

                return self::solveXnpv($values, $days, $initialGuess);
            }

            public static function rate(
                int $periods,
                float $payment,
                float $presentValue
            ): float {
                return self::rateFull($periods, $payment, $presentValue, 0.0, false);
            }

            public static function rateFull(
                int $periods,
                float $payment,
                float $presentValue,
                float $futureValue,
                bool $beginning
            ): float {
                if ($periods <= 0) {
                    throw new RuntimeException('le nombre de périodes doit être positif');
                }

                $low = -0.999999;
                $high = 10.0;
                $lowValue = self::rateValue($low, $periods, $payment, $presentValue, $futureValue, $beginning);
                $highValue = self::rateValue($high, $periods, $payment, $presentValue, $futureValue, $beginning);
                $attempts = 0;

                while (($lowValue * $highValue) > 0.0 && $attempts < 40) {
                    $high = $high * 2.0;
                    $highValue = self::rateValue($high, $periods, $payment, $presentValue, $futureValue, $beginning);
                    $attempts = $attempts + 1;
                }

                if (($lowValue * $highValue) > 0.0) {
                    throw new RuntimeException('RATE : aucune solution réelle trouvée');
                }

                for ($iteration = 0; $iteration < 200; $iteration = $iteration + 1) {
                    $middle = ($low + $high) / 2.0;
                    $middleValue = self::rateValue($middle, $periods, $payment, $presentValue, $futureValue, $beginning);

                    if (abs($middleValue) < 0.0000000001) {
                        return $middle;
                    }

                    if (($lowValue * $middleValue) <= 0.0) {
                        $high = $middle;
                        $highValue = $middleValue;
                    } else {
                        $low = $middle;
                        $lowValue = $middleValue;
                    }
                }

                return ($low + $high) / 2.0;
            }

            public static function compound(
                float $principal,
                float $rate,
                float $years,
                int $compoundsPerYear
            ): float {
                if ($compoundsPerYear <= 0) {
                    throw new RuntimeException('le nombre de capitalisations doit être positif');
                }

                return $principal * pow(
                    1.0 + ($rate / floatval($compoundsPerYear)),
                    $years * floatval($compoundsPerYear)
                );
            }

            public static function effectiveRate(float $nominal, int $periods): float
            {
                if ($periods <= 0) {
                    throw new RuntimeException('le nombre de périodes doit être positif');
                }

                return pow(1.0 + ($nominal / floatval($periods)), floatval($periods)) - 1.0;
            }

            public static function nominalRate(float $effective, int $periods): float
            {
                if ($periods <= 0) {
                    throw new RuntimeException('le nombre de périodes doit être positif');
                }

                return (pow($effective + 1.0, 1.0 / floatval($periods)) - 1.0)
                    * floatval($periods);
            }

            public static function totalPayment(
                float $rate,
                int $periods,
                float $presentValue
            ): float {
                return -self::pmt($rate, $periods, $presentValue) * floatval($periods);
            }

            public static function totalInterest(
                float $rate,
                int $periods,
                float $presentValue
            ): float {
                return self::totalPayment($rate, $periods, $presentValue) - $presentValue;
            }

            private static function when(bool $beginning): float
            {
                if ($beginning) {
                    return 1.0;
                }

                return 0.0;
            }

            private static function rateValue(
                float $rate,
                int $periods,
                float $payment,
                float $presentValue,
                float $futureValue,
                bool $beginning
            ): float {
                if ($rate == 0.0) {
                    return $futureValue + $presentValue + ($payment * floatval($periods));
                }

                $when = self::when($beginning);
                $compound = pow(1.0 + $rate, floatval($periods));

                return $futureValue
                    + ($presentValue * $compound)
                    + (($payment * (1.0 + $rate * $when) * ($compound - 1.0)) / $rate);
            }

            private static function npvDerivative(array<float> $values, float $rate): float
            {
                $result = 0.0;

                for ($index = 0; $index < count($values); $index = $index + 1) {
                    $result = $result
                        - ((floatval($index) * $values[$index])
                            / pow(1.0 + $rate, floatval($index) + 1.0));
                }

                return $result;
            }

            private static function solveNpv(array<float> $values, float $initialGuess): float
            {
                $rate = $initialGuess;
                $done = false;
                $found = false;

                for ($iteration = 0; $iteration < 100 && !$done; $iteration = $iteration + 1) {
                    $value = self::npv($rate, $values);

                    if (abs($value) < 0.0000000001) {
                        $found = true;
                        $done = true;
                    } else {
                        $derivative = self::npvDerivative($values, $rate);

                        if (abs($derivative) < 0.000000000001) {
                            $done = true;
                        } else {
                            $next = $rate - ($value / $derivative);

                            if ($next <= -0.999999) {
                                $done = true;
                            } else {
                                if (abs($next - $rate) < 0.0000000001) {
                                    $rate = $next;
                                    $found = true;
                                    $done = true;
                                } else {
                                    $rate = $next;
                                }
                            }
                        }
                    }
                }

                if ($found) {
                    return $rate;
                }

                return self::bisectNpv($values);
            }

            private static function bisectNpv(array<float> $values): float
            {
                $low = -0.999999;
                $high = 10.0;
                $lowValue = self::npv($low, $values);
                $highValue = self::npv($high, $values);
                $attempts = 0;

                while (($lowValue * $highValue) > 0.0 && $attempts < 40) {
                    $high = $high * 2.0;
                    $highValue = self::npv($high, $values);
                    $attempts = $attempts + 1;
                }

                if (($lowValue * $highValue) > 0.0) {
                    throw new RuntimeException('IRR : aucune racine réelle trouvée');
                }

                for ($iteration = 0; $iteration < 200; $iteration = $iteration + 1) {
                    $middle = ($low + $high) / 2.0;
                    $middleValue = self::npv($middle, $values);

                    if (abs($middleValue) < 0.0000000001) {
                        return $middle;
                    }

                    if (($lowValue * $middleValue) <= 0.0) {
                        $high = $middle;
                        $highValue = $middleValue;
                    } else {
                        $low = $middle;
                        $lowValue = $middleValue;
                    }
                }

                return ($low + $high) / 2.0;
            }

            private static function xnpvDerivative(
                array<float> $values,
                array<float> $days,
                float $rate
            ): float {
                $base = $days[0];
                $result = 0.0;

                for ($index = 0; $index < count($values); $index = $index + 1) {
                    $offset = ($days[$index] - $base) / 365.0;
                    $result = $result
                        - (($offset * $values[$index])
                            / pow(1.0 + $rate, $offset + 1.0));
                }

                return $result;
            }

            private static function solveXnpv(
                array<float> $values,
                array<float> $days,
                float $initialGuess
            ): float {
                $rate = $initialGuess;
                $done = false;
                $found = false;

                for ($iteration = 0; $iteration < 100 && !$done; $iteration = $iteration + 1) {
                    $value = self::xnpv($rate, $values, $days);

                    if (abs($value) < 0.0000000001) {
                        $found = true;
                        $done = true;
                    } else {
                        $derivative = self::xnpvDerivative($values, $days, $rate);

                        if (abs($derivative) < 0.000000000001) {
                            $done = true;
                        } else {
                            $next = $rate - ($value / $derivative);

                            if ($next <= -0.999999) {
                                $done = true;
                            } else {
                                if (abs($next - $rate) < 0.0000000001) {
                                    $rate = $next;
                                    $found = true;
                                    $done = true;
                                } else {
                                    $rate = $next;
                                }
                            }
                        }
                    }
                }

                if ($found) {
                    return $rate;
                }

                return self::bisectXnpv($values, $days);
            }

            private static function bisectXnpv(array<float> $values, array<float> $days): float
            {
                $low = -0.999999;
                $high = 10.0;
                $lowValue = self::xnpv($low, $values, $days);
                $highValue = self::xnpv($high, $values, $days);
                $attempts = 0;

                while (($lowValue * $highValue) > 0.0 && $attempts < 40) {
                    $high = $high * 2.0;
                    $highValue = self::xnpv($high, $values, $days);
                    $attempts = $attempts + 1;
                }

                if (($lowValue * $highValue) > 0.0) {
                    throw new RuntimeException('XIRR : aucune racine réelle trouvée');
                }

                for ($iteration = 0; $iteration < 200; $iteration = $iteration + 1) {
                    $middle = ($low + $high) / 2.0;
                    $middleValue = self::xnpv($middle, $values, $days);

                    if (abs($middleValue) < 0.0000000001) {
                        return $middle;
                    }

                    if (($lowValue * $middleValue) <= 0.0) {
                        $high = $middle;
                        $highValue = $middleValue;
                    } else {
                        $low = $middle;
                        $lowValue = $middleValue;
                    }
                }

                return ($low + $high) / 2.0;
            }
        }
        PHP;
}
