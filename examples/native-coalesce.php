<?php

$settings = ['name' => 'Cyonima'];
echo $settings['name'] ?? 'inconnu', "\n";
echo $settings['theme'] ?? 'sombre', "\n";

$values = [10, 20];
echo $values[1] ?? 0, " ", $values[4] ?? -1, "\n";

$fallback = $settings['missing'] ?? $settings['name'] ?? 'aucun';
echo $fallback, "\n";
