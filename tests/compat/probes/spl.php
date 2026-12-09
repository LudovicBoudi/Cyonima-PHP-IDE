<?php

declare(strict_types=1);

class Bag implements Countable
{
    public function count(): int
    {
        return 3;
    }
}

$bag = new Bag();
echo count($bag), "\n";
