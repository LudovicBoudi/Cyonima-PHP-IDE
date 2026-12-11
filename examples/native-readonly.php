<?php

class Point
{
    public readonly int $x;
    public readonly int $y;

    public function __construct(int $x, int $y)
    {
        $this->x = $x;
        $this->y = $y;
    }

    public function sum(): int
    {
        return $this->x + $this->y;
    }
}

$point = new Point(3, 4);
echo $point->x, "\n";
echo $point->sum(), "\n";
