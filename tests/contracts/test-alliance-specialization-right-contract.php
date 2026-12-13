<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/game/include/Core/Time.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/UserId.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/AccessLevel.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Slot.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/ResearchMode.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Conquest/CaptureResult.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Conquest/OasisCaptureResult.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Gid.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Unit.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Tribes.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Hero/ItemBtype.php';
require_once dirname(__DIR__, 2) . '/game/include/Game/Hero/ItemType.php';
require_once dirname(__DIR__, 2) . '/game/include/Model/AllianceModel.php';

use Model\AllianceModel;

$root = dirname(__DIR__, 2);
function failAllianceSpecializationContract(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

if (AllianceModel::MANAGE_SPECIALIZATION !== 256) {
    failAllianceSpecializationContract('The specialization right is permission bit 256.');
}
$all = (new ReflectionClassConstant(AllianceModel::class, 'ALL_RIGHTS'))->getValue();
if (($all & AllianceModel::MANAGE_SPECIALIZATION) === 0 || $all !== 511) {
    failAllianceSpecializationContract('Founders must hold every right, specialization included (511).');
}

echo "Alliance specialization right contract passed.\n";
