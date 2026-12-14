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

class Numbers implements Iterator
{
    /** @var array<int> */
    private array $values;

    private int $position = 0;

    /** @param array<int> $values */
    public function __construct(array $values)
    {
        $this->values = $values;
    }

    public function current(): int
    {
        return $this->values[$this->position];
    }

    public function key(): int
    {
        return $this->position;
    }

    public function next(): void
    {
        $this->position++;
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function valid(): bool
    {
        return $this->position < count($this->values);
    }
}

$bag = new Bag();
$label = new Tag();
echo count($bag), "\n";
echo $label, " ", 'x' . $label, "\n";

foreach (new Numbers([4, 5]) as $value) {
    echo $value;
}

echo "\n";
