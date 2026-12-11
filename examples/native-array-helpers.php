<?php

$keys = array_keys(['a' => 1, 'b' => 2]);
echo $keys[0], $keys[1], "\n";

$values = array_values(['a' => 10, 'b' => 20]);
echo $values[0], " ", $values[1], "\n";

if (in_array(2, [1, 2, 3])) {
    echo "found\n";
}

if (str_ends_with('hello', 'lo')) {
    echo "suffix\n";
}

echo str_repeat('ab', 3), "\n";
