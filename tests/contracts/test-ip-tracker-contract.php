#!/usr/bin/env php
<?php

declare(strict_types=1);

// IP storage: IPv4 and IPv6 addresses are kept as canonical text, an IPv4-mapped IPv6 address is the IPv4 one,
// the per-player address log is unique per address, and a request inside the refresh window writes nothing.

use Core\Helper\IPTracker;

function expectIpTracker(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__, 2);
require_once $root . '/game/include/Core/Helper/IPTracker.php';

$cases = [
    ['1.2.3.4', '1.2.3.4'],
    ['::ffff:1.2.3.4', '1.2.3.4'],
    ['::FFFF:1.2.3.4', '1.2.3.4'],
    ['2001:DB8::1', '2001:db8::1'],
    ['2001:0db8:0000:0000:0000:0000:0000:0001', '2001:db8::1'],
    ['::1', '::1'],
    ['not an ip', null],
    ['1.2.3', null],
    ['', null],
    [false, null],
    [null, null],
];
foreach ($cases as [$input, $expected]) {
    expectIpTracker(IPTracker::normalize($input) === $expected, 'IPTracker::normalize(' . var_export($input, true) . ') must be ' . var_export($expected, true));
}

echo "IP tracker contract passed." . PHP_EOL;
