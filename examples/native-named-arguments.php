<?php

class Rectangle
{
    public int $width;
    public int $height;

    public function __construct(int $width, int $height)
    {
        $this->width = $width;
        $this->height = $height;
    }

    public function area(): int
    {
        return $this->width * $this->height;
    }
}

function scale(int $value, int $factor = 2): int
{
    return $value * $factor;
}

echo scale(factor: 3, value: 4), "\n";
echo scale(value: 5), "\n";

$rectangle = new Rectangle(height: 5, width: 2);
echo $rectangle->area(), "\n";
