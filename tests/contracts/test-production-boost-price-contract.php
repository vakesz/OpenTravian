#!/usr/bin/env php
<?php

declare(strict_types=1);

use Core\Config;

function failProductionBoostPrice(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__, 2);
require_once $root . '/game/deployment/include/env.php';
require_once $root . '/game/include/bootstrap.php';

if ((int) Config::getInstance()->gold->productionBoostGold !== 5) {
    failProductionBoostPrice('The active local world must expose the official five-Gold production-bonus price.');
}

echo "Production boost price contract passed.\n";
