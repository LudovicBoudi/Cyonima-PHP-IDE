<?php

trait Greets
{
    public string $greeting = "bonjour";

    public function greet(string $name = "monde"): string
    {
        return $this->greeting . " " . $name;
    }
}

trait Counts
{
    private int $count = 0;

    public function bump(): int
    {
        $this->count = $this->count + 1;
        return $this->count;
    }
}

class Presenter
{
    use Greets, Counts;
}

$presenter = new Presenter();
echo $presenter->greet(), "\n";
echo $presenter->greet("alice"), "\n";
echo $presenter->bump(), $presenter->bump(), "\n";
