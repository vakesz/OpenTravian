#!/usr/bin/env php
<?php

declare(strict_types=1);

function failStatisticsCulturePointsContract(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

require_once __DIR__ . '/../../game/include/Core/Helper/RechartsMarkup.php';

$root = dirname(__DIR__, 2);
$referenceProgression = \Core\Helper\RechartsMarkup::areaValues(100, 99, [['day' => 12, 'value' => 85]], 12);
foreach (['>0</tspan>', '>25</tspan>', '>50</tspan>', '>85</tspan>'] as $tick) {
    if (!str_contains($referenceProgression, $tick)) {
        failStatisticsCulturePointsContract("Culture Points progression must retain the y-axis tick $tick for an 85-CP series.");
    }
}
if (str_contains($referenceProgression, '>75</tspan>')) {
    failStatisticsCulturePointsContract('Culture Points progression must not add a non-reference 75-CP tick to the 85-CP series.');
}

echo "Statistics Culture Points contract passed.\n";
