<?php

/**
 * @return array<int>
 */
function pair(): array
{
    return [3, 4];
}

[$left, $right] = pair();
echo $left + $right, "\n";

[$first, , $third] = [1, 2, 3];
echo $first + $third, "\n";

$map = ['x' => 10, 'y' => 20];
['y' => $why, 'x' => $ex] = $map;
echo $ex, "/", $why, "\n";

[$left, $right] = [$right, $left];
echo $left, "/", $right, "\n";
