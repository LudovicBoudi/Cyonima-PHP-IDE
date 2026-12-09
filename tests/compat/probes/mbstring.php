<?php

declare(strict_types=1);

echo mb_strlen('héllo'), "\n";
echo mb_substr('héllo', 1, 3), "\n";
echo mb_strtoupper('héllo'), "\n";
echo mb_strpos('héllo', 'llo'), "\n";

if (mb_check_encoding('héllo')) {
    echo "utf8\n";
} else {
    echo "invalid\n";
}

$parts = mb_str_split('héllo', 2);
echo count($parts), " ", $parts[0], " ", $parts[1], " ", $parts[2], "\n";
