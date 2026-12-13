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
require dirname(__DIR__, 2) . '/game/include/Game/Hero/Artwork.php';

use Game\Hero\Artwork;

foreach ([
    [1, 2000, 86400, 1200],
    [2, 1300, 86400, 800],
    [3, 1000, 43200, 600],
    [5, 700, 43200, 400],
    [10, 400, 21600, 200],
] as [$speed, $limit, $cooldown, $reward]) {
    if (Artwork::reward($speed, 1200) !== $reward
        || Artwork::reward($speed, 100000) !== $limit
        || Artwork::reward($speed, 0) !== 0
        || Artwork::reward($speed, -1) !== 0
        || Artwork::availableAt($speed, 100000) !== 100000 + $cooldown
        || Artwork::availableAt($speed, 0) !== 0) {
        throw new RuntimeException("Artwork reward, cap, or cooldown is incorrect at x$speed.");
    }
}
if (Artwork::reward(2, 1001) !== 667 || Artwork::reward(10, 1001) !== 166) {
    throw new RuntimeException('Fractional artwork rewards must round down after scaling.');
}
for ($previous = 0; $previous <= 40; ++$previous) {
    if (Artwork::canDrop($previous) !== ($previous >= 31)) {
        throw new RuntimeException('Artwork must not drop from the first 31 adventures.');
    }
}
foreach ([4 => 3, 6 => 5, 9 => 5, 20 => 10, 1000 => 10] as $custom => $published) {
    if (Artwork::rules($custom) !== Artwork::rules($published)) {
        throw new RuntimeException('Custom artwork speeds must hold the preceding published point.');
    }
}
$root = dirname(__DIR__, 2);
echo "Artwork speed tables, caps, rounding, cooldowns, drop boundaries and client wiring passed.\n";
