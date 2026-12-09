<?php

declare(strict_types=1);

class Bag implements Countable
{
    public function count(): int
    {
        return 3;
    }
}

class Tag implements Stringable
{
    public function __toString(): string
    {
        return 'label';
    }
}

$bag = new Bag();
$label = new Tag();
echo count($bag), "\n";
echo $label, " ", 'x' . $label, "\n";
