<?php

enum Suit
{
    case Hearts;
    case Spades;
    case Clubs;
}

function describe(Suit $suit): string
{
    if ($suit === Suit::Spades) {
        return "spade:" . $suit->name;
    }

    return "other:" . $suit->name;
}

$hearts = Suit::Hearts;
echo describe($hearts), "\n";
echo describe(Suit::Spades), "\n";
echo $hearts->name, "\n";

if ($hearts !== Suit::Clubs) {
    echo "different\n";
}
