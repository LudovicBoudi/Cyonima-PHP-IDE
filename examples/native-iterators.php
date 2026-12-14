<?php

class IntList implements Iterator
{
    /** @var array<int> */
    private array $items;

    private int $position = 0;

    /**
     * @param array<int> $items
     */
    public function __construct(array $items)
    {
        $this->items = $items;
    }

    public function current(): int
    {
        return $this->items[$this->position];
    }

    public function key(): int
    {
        return $this->position;
    }

    public function next(): void
    {
        $this->position = $this->position + 1;
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function valid(): bool
    {
        return $this->position < count($this->items);
    }
}

$total = 0;

foreach (new IntList([2, 3, 4]) as $key => $value) {
    echo $key, ":", $value, " ";
    $total = $total + $value;
}

echo "total=", $total, "\n";
