<?php

function maybeValue(bool $present): ?int
{
    if ($present) {
        return 5;
    }

    return null;
}

class Settings
{
    public ?string $name;
    public static ?string $mode = null;

    public function __construct(?string $name)
    {
        $this->name = $name;
    }
}

$value = maybeValue(false);
$value ??= 9;
echo $value, "\n";

$settings = new Settings(null);
$settings->name ??= "default";
echo $settings->name, "\n";

Settings::$mode ??= "dev";
echo Settings::$mode, "\n";
