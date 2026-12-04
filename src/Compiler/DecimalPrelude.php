<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

/**
 * Prélude décimal et monétaire natif.
 *
 * `Decimal` stocke une valeur exacte sous la forme `units / 10^scale` avec des
 * entiers 64 bits. `Money` s’appuie dessus avec une devise et une échelle.
 * Aucune dépendance externe : GMP/libmpdec pourront remplacer le stockage
 * interne plus tard sans changer l’API publique.
 */
final class DecimalPrelude
{
    public const SOURCE = <<<'PHP'
        <?php

        namespace Cyonima\Math;

        use RuntimeException;

        final class Decimal
        {
            private int $units;
            private int $scale;

            public function __construct(int $units, int $scale)
            {
                if ($scale < 0) {
                    throw new RuntimeException('l’échelle décimale doit être positive');
                }

                $this->units = $units;
                $this->scale = $scale;
            }

            public static function zero(): Decimal
            {
                return new Decimal(0, 0);
            }

            public static function fromInt(int $value): Decimal
            {
                return new Decimal($value, 0);
            }

            public static function fromString(string $value): Decimal
            {
                $text = trim($value);

                if ($text === '') {
                    throw new RuntimeException('décimal vide');
                }

                $sign = 1;

                if (substr_len($text, 0, 1) === '-') {
                    $sign = -1;
                    $text = substr($text, 1);
                } elseif (substr_len($text, 0, 1) === '+') {
                    $text = substr($text, 1);
                }

                if ($text === '') {
                    throw new RuntimeException('décimal invalide');
                }

                $integerPart = '';
                $fractionPart = '';
                $seenDot = false;

                for ($index = 0; $index < strlen($text); $index = $index + 1) {
                    $character = substr_len($text, $index, 1);

                    if ($character === '.') {
                        if ($seenDot) {
                            throw new RuntimeException('décimal invalide : ' . $value);
                        }

                        $seenDot = true;
                    } else {
                        if (!str_contains('0123456789', $character)) {
                            throw new RuntimeException('décimal invalide : ' . $value);
                        }

                        if ($seenDot) {
                            $fractionPart = $fractionPart . $character;
                        } else {
                            $integerPart = $integerPart . $character;
                        }
                    }
                }

                if ($integerPart === '' && $fractionPart === '') {
                    throw new RuntimeException('décimal invalide : ' . $value);
                }

                if ($integerPart === '') {
                    $integerPart = '0';
                }

                $scale = strlen($fractionPart);
                $units = intval($integerPart) * self::pow10($scale);

                if ($fractionPart !== '') {
                    $units = $units + intval($fractionPart);
                }

                if ($units === 0) {
                    $sign = 1;
                }

                return new Decimal($sign * $units, $scale);
            }

            public function units(): int
            {
                return $this->units;
            }

            public function scale(): int
            {
                return $this->scale;
            }

            public function add(Decimal $other): Decimal
            {
                $scale = $this->scale;

                if ($other->scale > $scale) {
                    $scale = $other->scale;
                }

                $left = self::checkMultiply($this->units, self::pow10($scale - $this->scale));
                $right = self::checkMultiply($other->units, self::pow10($scale - $other->scale));

                return new Decimal(self::checkAdd($left, $right), $scale);
            }

            public function subtract(Decimal $other): Decimal
            {
                $scale = $this->scale;

                if ($other->scale > $scale) {
                    $scale = $other->scale;
                }

                $left = self::checkMultiply($this->units, self::pow10($scale - $this->scale));
                $right = self::checkMultiply($other->units, self::pow10($scale - $other->scale));

                return new Decimal(self::checkSubtract($left, $right), $scale);
            }

            public function multiply(Decimal $other): Decimal
            {
                return new Decimal(
                    self::checkMultiply($this->units, $other->units),
                    $this->scale + $other->scale
                );
            }

            public function divide(Decimal $other, int $scale): Decimal
            {
                if ($other->units === 0) {
                    throw new RuntimeException('division décimale par zéro');
                }

                $exponent = $scale + $other->scale - $this->scale;
                $numerator = $this->units;
                $denominator = $other->units;

                if ($exponent >= 0) {
                    $numerator = self::checkMultiply($numerator, self::pow10($exponent));
                } else {
                    $denominator = self::checkMultiply($denominator, self::pow10(-$exponent));
                }

                $quotient = intdiv($numerator, $denominator);
                $remainder = $numerator % $denominator;
                $absoluteRemainder = $remainder;

                if ($absoluteRemainder < 0) {
                    $absoluteRemainder = -$absoluteRemainder;
                }

                $absoluteDenominator = $denominator;

                if ($absoluteDenominator < 0) {
                    $absoluteDenominator = -$absoluteDenominator;
                }

                if ($absoluteRemainder * 2 >= $absoluteDenominator) {
                    $positive = ($numerator >= 0 && $denominator > 0)
                        || ($numerator < 0 && $denominator < 0);

                    if ($positive) {
                        $quotient = $quotient + 1;
                    } else {
                        $quotient = $quotient - 1;
                    }
                }

                return new Decimal($quotient, $scale);
            }

            public function negate(): Decimal
            {
                return new Decimal(-$this->units, $this->scale);
            }

            public function abs(): Decimal
            {
                if ($this->units < 0) {
                    return new Decimal(-$this->units, $this->scale);
                }

                return new Decimal($this->units, $this->scale);
            }

            public function round(int $scale): Decimal
            {
                if ($scale < 0) {
                    throw new RuntimeException('l’échelle d’arrondi doit être positive');
                }

                if ($scale === $this->scale) {
                    return new Decimal($this->units, $scale);
                }

                if ($scale > $this->scale) {
                    return new Decimal(
                        self::checkMultiply($this->units, self::pow10($scale - $this->scale)),
                        $scale
                    );
                }

                $factor = self::pow10($this->scale - $scale);
                $quotient = intdiv($this->units, $factor);
                $remainder = $this->units % $factor;
                $absolute = $remainder;

                if ($absolute < 0) {
                    $absolute = -$absolute;
                }

                if ($absolute * 2 >= $factor) {
                    if ($this->units >= 0) {
                        $quotient = $quotient + 1;
                    } else {
                        $quotient = $quotient - 1;
                    }
                }

                return new Decimal($quotient, $scale);
            }

            public function compare(Decimal $other): int
            {
                $scale = $this->scale;

                if ($other->scale > $scale) {
                    $scale = $other->scale;
                }

                $left = self::checkMultiply($this->units, self::pow10($scale - $this->scale));
                $right = self::checkMultiply($other->units, self::pow10($scale - $other->scale));

                if ($left < $right) {
                    return -1;
                }

                if ($left > $right) {
                    return 1;
                }

                return 0;
            }

            public function equals(Decimal $other): bool
            {
                return $this->compare($other) === 0;
            }

            public function isZero(): bool
            {
                return $this->units === 0;
            }

            public function isPositive(): bool
            {
                return $this->units > 0;
            }

            public function isNegative(): bool
            {
                return $this->units < 0;
            }

            public function toFloat(): float
            {
                return floatval($this->units) / floatval(self::pow10($this->scale));
            }

            public function toString(): string
            {
                $units = $this->units;
                $sign = '';

                if ($units < 0) {
                    $sign = '-';
                    $units = -$units;
                }

                $digits = strval($units);

                while (strlen($digits) <= $this->scale) {
                    $digits = '0' . $digits;
                }

                if ($this->scale === 0) {
                    return $sign . $digits;
                }

                $length = strlen($digits);

                return $sign
                    . substr_len($digits, 0, $length - $this->scale)
                    . '.'
                    . substr_len($digits, $length - $this->scale, $this->scale);
            }

            private static function maxInt(): int
            {
                return 9223372036854775807;
            }

            private static function checkMultiply(int $left, int $right): int
            {
                if ($left === 0 || $right === 0) {
                    return 0;
                }

                $absoluteLeft = $left;

                if ($absoluteLeft < 0) {
                    $absoluteLeft = -$absoluteLeft;
                }

                $absoluteRight = $right;

                if ($absoluteRight < 0) {
                    $absoluteRight = -$absoluteRight;
                }

                if ($absoluteLeft > intdiv(self::maxInt(), $absoluteRight)) {
                    throw new RuntimeException('dépassement décimal');
                }

                return $left * $right;
            }

            private static function checkAdd(int $left, int $right): int
            {
                $max = self::maxInt();
                $min = -$max - 1;

                if ($right > 0 && $left > $max - $right) {
                    throw new RuntimeException('dépassement décimal');
                }

                if ($right < 0 && $left < $min - $right) {
                    throw new RuntimeException('dépassement décimal');
                }

                return $left + $right;
            }

            private static function checkSubtract(int $left, int $right): int
            {
                $max = self::maxInt();
                $min = -$max - 1;

                if ($right < 0 && $left > $max + $right) {
                    throw new RuntimeException('dépassement décimal');
                }

                if ($right > 0 && $left < $min + $right) {
                    throw new RuntimeException('dépassement décimal');
                }

                return $left - $right;
            }

            private static function pow10(int $exponent): int
            {
                if ($exponent < 0) {
                    throw new RuntimeException('exposant décimal négatif');
                }

                $result = 1;

                for ($index = 0; $index < $exponent; $index = $index + 1) {
                    if ($result > intdiv(self::maxInt(), 10)) {
                        throw new RuntimeException('échelle décimale trop grande');
                    }

                    $result = $result * 10;
                }

                return $result;
            }
        }

        final class Money
        {
            private int $minorUnits;
            private string $currency;
            private int $scale;

            public function __construct(int $minorUnits, string $currency, int $scale)
            {
                if ($scale < 0) {
                    throw new RuntimeException('l’échelle monétaire doit être positive');
                }

                if ($currency === '') {
                    throw new RuntimeException('devise vide');
                }

                $this->minorUnits = $minorUnits;
                $this->currency = $currency;
                $this->scale = $scale;
            }

            public static function of(string $amount, string $currency, int $scale): Money
            {
                $decimal = Decimal::fromString($amount)->round($scale);

                return new Money($decimal->units(), $currency, $scale);
            }

            public static function fromMinor(
                int $minorUnits,
                string $currency,
                int $scale
            ): Money {
                return new Money($minorUnits, $currency, $scale);
            }

            public function minorUnits(): int
            {
                return $this->minorUnits;
            }

            public function currency(): string
            {
                return $this->currency;
            }

            public function scale(): int
            {
                return $this->scale;
            }

            public function amount(): Decimal
            {
                return new Decimal($this->minorUnits, $this->scale);
            }

            public function add(Money $other): Money
            {
                $this->assertSameCurrency($other);
                $scale = $this->scale;

                if ($other->scale > $scale) {
                    $scale = $other->scale;
                }

                $left = $this->amount()->round($scale)->units();
                $right = $other->amount()->round($scale)->units();

                return new Money($left + $right, $this->currency, $scale);
            }

            public function subtract(Money $other): Money
            {
                $this->assertSameCurrency($other);
                $scale = $this->scale;

                if ($other->scale > $scale) {
                    $scale = $other->scale;
                }

                $left = $this->amount()->round($scale)->units();
                $right = $other->amount()->round($scale)->units();

                return new Money($left - $right, $this->currency, $scale);
            }

            public function multiply(Decimal $factor, int $scale): Money
            {
                $result = $this->amount()->multiply($factor)->round($scale);

                return new Money($result->units(), $this->currency, $scale);
            }

            public function percentage(Decimal $rate, int $scale): Money
            {
                $result = $this->amount()->multiply($rate)->divide(
                    Decimal::fromInt(100),
                    $scale
                );

                return new Money($result->units(), $this->currency, $scale);
            }

            /** @return array<Money> */
            public function allocate(array<int> $ratios): array
            {
                if ($this->minorUnits < 0) {
                    throw new RuntimeException('allocation d’un montant négatif impossible');
                }

                $total = 0;

                for ($index = 0; $index < count($ratios); $index = $index + 1) {
                    if ($ratios[$index] < 0) {
                        throw new RuntimeException('ratio d’allocation négatif');
                    }

                    $total = $total + $ratios[$index];
                }

                if ($total <= 0 || count($ratios) === 0) {
                    throw new RuntimeException('ratios d’allocation invalides');
                }

                $shares = [];
                $remainders = [];
                $assigned = 0;

                for ($index = 0; $index < count($ratios); $index = $index + 1) {
                    $product = $this->amount()
                        ->multiply(Decimal::fromInt($ratios[$index]))
                        ->units();
                    $share = intdiv($product, $total);
                    $shares[] = $share;
                    $remainders[] = $product % $total;
                    $assigned = $assigned + $share;
                }

                $left = $this->minorUnits - $assigned;

                for ($step = 0; $step < $left; $step = $step + 1) {
                    $best = 0;
                    $bestValue = $remainders[0];

                    for ($index = 1; $index < count($remainders); $index = $index + 1) {
                        if ($remainders[$index] > $bestValue) {
                            $best = $index;
                            $bestValue = $remainders[$index];
                        }
                    }

                    $shares[$best] = $shares[$best] + 1;
                    $remainders[$best] = -1;
                }

                $result = [];

                for ($index = 0; $index < count($shares); $index = $index + 1) {
                    $result[] = new Money($shares[$index], $this->currency, $this->scale);
                }

                return $result;
            }

            public function compare(Money $other): int
            {
                $this->assertSameCurrency($other);

                return $this->amount()->compare($other->amount());
            }

            public function equals(Money $other): bool
            {
                return $this->currency === $other->currency
                    && $this->compare($other) === 0;
            }

            public function isZero(): bool
            {
                return $this->minorUnits === 0;
            }

            public function isPositive(): bool
            {
                return $this->minorUnits > 0;
            }

            public function isNegative(): bool
            {
                return $this->minorUnits < 0;
            }

            public function format(): string
            {
                return $this->amount()->toString() . ' ' . $this->currency;
            }

            private function assertSameCurrency(Money $other): void
            {
                if ($this->currency !== $other->currency) {
                    throw new RuntimeException(
                        'devises incompatibles : ' . $this->currency
                        . ' et ' . $other->currency
                    );
                }
            }
        }
        PHP;
}
