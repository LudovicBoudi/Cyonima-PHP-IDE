<?php

interface HasLabel
{
    public function label(): string;
}

interface CountableLabel extends HasLabel
{
    public function count(): int;
}

enum Suit implements CountableLabel
{
    case Hearts;
    case Spades;

    public function label(): string
    {
        return $this === self::Hearts ? "coeur" : "pique";
    }

    public function count(): int
    {
        return 4;
    }
}

function describe(HasLabel $item): string
{
    return $item->label();
}

function total(Countable $items): int
{
    return count($items);
}

echo describe(Suit::Spades), "\n";
echo total(Suit::Hearts), "\n";

if (Suit::Hearts instanceof HasLabel) {
    echo "interface ok\n";
}
