<?php

function maxValue(int $left, int $right): int
{
    return $left > $right ? $left : $right;
}

class Member
{
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }
}

function memberLabel(?Member $member): string
{
    return $member === null ? "absent" : $member->name;
}

echo maxValue(3, 7), "\n";
echo memberLabel(null), " ", memberLabel(new Member("alice")), "\n";

$enabled = false;
$value = $enabled ?: true;

if ($value) {
    echo "actif\n";
}
