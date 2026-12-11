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
}

$status = Status::Active;
echo $status->name, "=", $status->value, "\n";
echo Status::from("off")->name, "\n";
echo Priority::High->value, "\n";

$missing = Status::tryFrom("missing");

if ($missing === null) {
    echo "absent\n";
}
