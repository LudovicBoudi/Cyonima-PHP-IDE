<?php

/**
 * @param array<int|string> $values
 */
function render(array $values): string
{
    $out = '';

    foreach ($values as $value) {
        if (is_int($value)) {
            $out = $out . '[' . $value . ']';
        } else {
            $out = $out . '(' . $value . ')';
        }
    }

    return $out;
}

/**
 * @param array<string,int|string> $settings
 */
function settings(array $settings): string
{
    $out = '';

    foreach ($settings as $key => $value) {
        if (is_int($value)) {
            $out = $out . $key . '=' . $value . ';';
        } else {
            $out = $out . $key . '=' . $value . ';';
        }
    }

    return $out;
}

echo render([1, 'a', 2]), "\n";
echo settings(['workers' => 4, 'mode' => 'fast']), "\n";
