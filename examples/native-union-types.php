<?php

class Tag implements Stringable
{
    public function __construct(private string $label)
    {
    }

    public function __toString(): string
    {
        return $this->label;
    }
}

function describe(string|Stringable $value): string
{
    if (is_string($value)) {
        return "texte:" . $value;
    }

    return "objet:" . $value;
}

function maybe(int|string|null $value): string
{
    if (is_null($value)) {
        return "aucun";
    }

    if (is_int($value)) {
        return "entier:" . $value;
    }

    return "chaîne:" . $value;
}

echo describe("bonjour"), "\n";
echo describe(new Tag("étiquette")), "\n";
echo maybe(null), " ", maybe(3), " ", maybe("x"), "\n";
