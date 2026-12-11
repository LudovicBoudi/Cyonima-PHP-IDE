<?php

enum Status: string
{
    case Active = "active";
    case Off = "off";
}

enum Priority: int
{
    case Low = 1;
    case High = 10;

    public function label(): string
    {
        return $this->name . "(" . strval($this->value) . ")";
    }

    public static function high(): Priority
    {
        return self::High;
    }
}

$status = Status::Active;
echo $status->name, "=", $status->value, "\n";
echo Status::from("off")->name, "\n";
echo Priority::High->value, "\n";
echo Priority::High->label(), "\n";
echo Priority::high()->label(), "\n";
echo match ($status) {
    Status::Active => "actif",
    Status::Off => "inactif",
}, "\n";

$missing = Status::tryFrom("missing");

if ($missing === null) {
    echo "absent\n";
}
