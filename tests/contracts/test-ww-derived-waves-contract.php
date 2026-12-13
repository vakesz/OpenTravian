<?php

declare(strict_types=1);

// Wonder-of-the-World level-up waves: shape from the strongest offenders' troops, magnitude from the
// retained per-level curve. Pure-derivation checks only (no DB): attack values are the Natar tribe's
// base attack per unit number from Formulas unit data (tribe 5, slots 1-8) — the race the waves are
// sent and resolved with, so budgets here are battle attack, not Nature-tribe attack.

require_once dirname(__DIR__, 2) . '/game/include/Model/WonderOfTheWorldModel.php';

use Model\WonderOfTheWorldModel;

function expectWaves(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$attack = [1 => 20, 2 => 65, 3 => 100, 4 => 0, 5 => 155, 6 => 170, 7 => 250, 8 => 60];
$waveAttack = static function (array $wave) use ($attack): float {
    $total = 0.0;
    foreach ($wave as $nr => $count) {
        $total += $count * ($attack[$nr] ?? 0);
    }

    return $total;
};

// Reference budget for level 50 from the former hard-coded table (both waves).
$reference50 = [
    [1 => 0, 8522, 9038, 0, 10551, 10883, 35, 0],
    [1 => 0, 224, 0, 0, 757, 335, 83, 54],
];
$referenceBudget = $waveAttack($reference50[0]) + $waveAttack($reference50[1]);

// No offender troops: the curve shape is reused, so total strength stays comparable (rounding only).
$fallback = WonderOfTheWorldModel::deriveWaves(50, [], $attack);
expectWaves(count($fallback) === 2, 'Exactly two waves must be derived.');
$fallbackBudget = $waveAttack($fallback[0]) + $waveAttack($fallback[1]);
expectWaves(
    abs($fallbackBudget - $referenceBudget) / $referenceBudget < 0.01,
    "Fallback waves must keep the level-50 strength budget (got $fallbackBudget, want ~$referenceBudget)."
);
expectWaves(
    $waveAttack($fallback[0]) > $waveAttack($fallback[1]),
    'The first wave must carry the larger share, as in the retained curve.'
);

// Offenders were all slot 2: the derived attack must come (almost) entirely from slot 2 at the same budget.
$allSlotTwo = WonderOfTheWorldModel::deriveWaves(50, [2 => 100000], $attack);
$slotTwoShare = ($allSlotTwo[0][2] * $attack[2] + $allSlotTwo[1][2] * $attack[2])
    / max(1.0, $waveAttack($allSlotTwo[0]) + $waveAttack($allSlotTwo[1]));
expectWaves($slotTwoShare > 0.99, 'An all-slot-2 offender pool must shape the waves to slot 2.');
$shapedBudget = $waveAttack($allSlotTwo[0]) + $waveAttack($allSlotTwo[1]);
expectWaves(
    abs($shapedBudget - $referenceBudget) / $referenceBudget < 0.01,
    "Shaped waves must keep the level-50 strength budget (got $shapedBudget, want ~$referenceBudget)."
);

// A unit number with zero attack can never carry derived counts.
$noAttack = $attack;
$noAttack[2] = 0;
$zeroed = WonderOfTheWorldModel::deriveWaves(50, [2 => 100000, 6 => 100], $noAttack);
expectWaves($zeroed[0][2] === 0 && $zeroed[1][2] === 0, 'Zero-attack unit numbers must stay at zero.');

// Levels between curve entries use the nearest defined level at or below; below the curve clamps to its start.
$between = WonderOfTheWorldModel::deriveWaves(52, [], $attack);
expectWaves($between === $fallback, 'Level 52 must derive from the level-50 curve entry.');
$below = WonderOfTheWorldModel::deriveWaves(1, [], $attack);
expectWaves(count($below) === 2 && $waveAttack($below[0]) + $waveAttack($below[1]) > 0, 'Level 1 must clamp to the first curve entry.');

echo "WW derived waves contract passed.\n";
