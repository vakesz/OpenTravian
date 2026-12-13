<?php

declare(strict_types=1);

use Game\Installer\InstallInput;
use Model\NatarsModel;

// Natar farm villages: the install option, the headless variable, the spread, and the Natar AI rules.

$root = dirname(__DIR__, 2);
require_once $root . '/game/include/Core/Time.php';
require_once $root . '/game/include/Game/UserId.php';
require_once $root . '/game/include/Game/AccessLevel.php';
require_once $root . '/game/include/Game/Slot.php';
require_once $root . '/game/include/Game/ResearchMode.php';
require_once $root . '/game/include/Game/Conquest/CaptureResult.php';
require_once $root . '/game/include/Game/Conquest/OasisCaptureResult.php';
require_once $root . '/game/include/Game/Gid.php';
require_once $root . '/game/include/Game/Unit.php';
require_once $root . '/game/include/Game/Hero/ItemBtype.php';
require_once $root . '/game/include/Game/Hero/ItemType.php';
foreach (['WorldSpeedProfile', 'FinishConstruction', 'Tribes', 'WorldOverrides', 'SupportContact', 'SmtpConfig', 'Installer/InstallInput'] as $class) {
    require_once $root . '/game/include/Game/' . $class . '.php';
}

function expectFarmVillages(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

expectFarmVillages(array_keys(InstallInput::FARM_VILLAGE_PRESETS) === [0, 40, 150, 400], 'The Quick install offers None, 40, 150 and 400.');
$defaults = InstallInput::defaults();
$base = ['setup_mode' => 'simple', 'multihunter_password' => 'a-long-password-1'];
expectFarmVillages(InstallInput::fromSubmission($base + ['farm_preset' => '150'], $defaults)[0]['farm_villages'] === '150', 'The Quick install takes a preset.');
expectFarmVillages(InstallInput::fromSubmission($base + ['farm_preset' => '77'], $defaults)[0]['farm_villages'] === '0', 'The Quick install ignores a count that is not a preset.');
[$values, $errors] = InstallInput::fromSubmission(['setup_mode' => 'advanced', 'farm_villages' => '77'] + $base, $defaults);
expectFarmVillages($values['farm_villages'] === '77' && !preg_grep('/farm village/', $errors), 'Advanced takes any count.');
[, $errors] = InstallInput::fromSubmission(['setup_mode' => 'advanced', 'farm_villages' => '1001'] + $base, $defaults);
expectFarmVillages(count(preg_grep('/farm village count/', $errors)) === 1, 'Advanced refuses more than the limit.');

// The spread is exact and weighted to the inside.
require_once $root . '/game/include/Model/NatarsModel.php';
foreach ([1, 7, 40, 150, 400, 1000] as $count) {
    $cells = NatarsModel::farmCells($count);
    expectFarmVillages(count($cells) === 12 && array_sum($cells) === $count && min($cells) >= 0, "$count villages fill twelve cells exactly.");
    if ($count >= 40) {
        expectFarmVillages(array_sum(array_slice($cells, 0, 4)) > array_sum(array_slice($cells, 8, 4)), "$count villages have more in the inner band than the outer one.");
        expectFarmVillages(max(array_slice($cells, 0, 4)) - min(array_slice($cells, 0, 4)) <= 1, "$count villages are even over the quarters.");
    }
}


echo "Farm villages contract passed.\n";
