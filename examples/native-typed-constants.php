<?php

interface Limits
{
    const int INTERFACE_MAX = 3;
}

class Settings
{
    const int MAX = 10;
    const string NAME = "x";
    const ?int OPTIONAL = null;

    public const float RATIO = 1;
}

enum Suit
{
    case Hearts;

    const int ENUM_VALUE = 4;
}

echo Settings::MAX, " ", Settings::NAME, " ", Settings::RATIO, "\n";
echo Settings::OPTIONAL === null ? "null" : "set";
echo " ", Limits::INTERFACE_MAX, " ", Suit::ENUM_VALUE, "\n";
