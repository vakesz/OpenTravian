<?php

declare(strict_types=1);

// Master Builder commence ETA: seconds until stock plus hourly production covers each cost.
// Pure-function checks (no DB); the crop rate passed in is the net figure the game accrues with
// (cropp − pop − upkeep), so these cases pin positive, zero and negative net-crop behaviour.

require_once dirname(__DIR__, 2) . '/game/include/Core/Time.php';
require_once dirname(__DIR__, 2) . '/game/include/Model/MasterBuilder.php';

use Model\MasterBuilder;

function expectEta(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$eta = static fn (array $stock, array $costs, array $perHour, array $caps = []): int =>
    MasterBuilder::resourcesEtaSeconds($stock, $costs, $perHour, $caps);

// Everything already in stock: no wait.
expectEta($eta([100, 100, 100, 100], [50, 50, 50, 50], [0, 0, 0, 0]) === 0, 'Covered costs must have ETA 0.');

// Fractional stock is floored the way the resource check floors it: 99.9 covers a cost of 99, not 100.
expectEta($eta([99.9, 0, 0, 0], [99, 0, 0, 0], [0, 0, 0, 0]) === 0, 'Floored stock 99 must cover cost 99.');
expectEta($eta([99.9, 0, 0, 0], [100, 0, 0, 0], [10, 0, 0, 0]) === 360, 'A deficit of 1 at 10/h must take 360s.');

// The binding resource is the slowest deficit: 100 wood lacking at 50/h = 2h beats 10 clay at 100/h.
expectEta(
    $eta([0, 0, 0, 0], [100, 10, 0, 0], [50, 100, 0, 0]) === 7200,
    'ETA must be the maximum per-resource wait.'
);

// Minus crop: a deficient crop cost with net crop rate ≤ 0 is unreachable at current rates.
expectEta(
    $eta([0, 0, 0, 10], [0, 0, 0, 100], [100, 100, 100, -5]) === MasterBuilder::UNREACHABLE_ETA_SECONDS,
    'Negative net crop must not fabricate a finite ETA.'
);
expectEta(
    $eta([0, 0, 0, 10], [0, 0, 0, 100], [100, 100, 100, 0]) === MasterBuilder::UNREACHABLE_ETA_SECONDS,
    'Zero net crop must not fabricate a finite ETA.'
);
// ...but a crop cost already covered by stock waits for nothing, even in minus crop.
expectEta(
    $eta([0, 0, 0, 100], [0, 0, 0, 100], [0, 0, 0, -5]) === 0,
    'Covered crop cost has ETA 0 even with negative net crop.'
);

// A cost above the storage cap can never be held: unreachable even with production.
expectEta(
    $eta([0, 0, 0, 0], [0, 0, 0, 5000], [100, 100, 100, 100], [1000, 1000, 1000, 4000])
        === MasterBuilder::UNREACHABLE_ETA_SECONDS,
    'A cost above the crop cap must be unreachable.'
);

echo "Master Builder ETA contract passed.\n";
