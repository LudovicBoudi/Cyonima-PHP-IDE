<?php

class Point
{
    public function __construct(
        public readonly int $x,
        private int $y = 0,
    ) {
    }

    public function sum(): int
    {
        return $this->x + $this->y;
    }
}

class Counter
{
    public function __construct(public int $value)
    {
    }

    public function increment(): void
    {
        $this->value = $this->value + 1;
    }
}

$point = new Point(2, 3);
echo $point->sum(), "\n";

$counter = new Counter(1);
$counter->increment();
echo $counter->value, "\n";
