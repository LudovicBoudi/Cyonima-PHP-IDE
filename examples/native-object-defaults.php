<?php

class User
{
    public function __construct(public string $name)
    {
    }
}

/**
 * @param array<string,string> $values
 */
function describe(array $values = []): string
{
    if (isset($values['name'])) {
        return 'nom:' . $values['name'];
    }

    return 'vide';
}

function label(object $value): string
{
    if ($value instanceof User) {
        return $value->name;
    }

    return 'inconnu';
}

function pick(int $kind): string|object
{
    if ($kind === 1) {
        return new User('alice');
    }

    return 'texte';
}

echo describe(), "\n";
echo describe(['name' => 'bob']), "\n";
echo label(new User('carol')), "\n";

$value = pick(1);

if ($value instanceof User) {
    echo 'choisi:' . $value->name, "\n";
}
