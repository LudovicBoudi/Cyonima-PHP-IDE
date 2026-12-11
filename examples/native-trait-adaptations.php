<?php

trait GreetingA
{
    public function hello(): string
    {
        return "A";
    }
}

trait GreetingB
{
    public function hello(): string
    {
        return "B";
    }
}

class Adapted
{
    use GreetingA, GreetingB {
        GreetingA::hello insteadof GreetingB;
        GreetingB::hello as bye;
    }
}

$adapted = new Adapted();
echo $adapted->hello(), $adapted->bye(), "\n";
