<?php

class Profile
{
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function greeting(): string
    {
        return "bonjour " . $this->name;
    }
}

function describe(?Profile $profile): string
{
    $message = $profile?->greeting();

    if ($message === null) {
        return "profil absent";
    }

    return $message;
}

echo describe(new Profile("alice")), "\n";
echo describe(null), "\n";
