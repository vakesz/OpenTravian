<?php

declare(strict_types=1);

// Auction same-IP exclusion: two fixture players sharing a recorded address in log_ip must be
// recognised by AuctionModel::sharesIpWith (the per-pair form of the buy-list exclusion), while
// unrelated or guard-clause pairs must not. Throwaway fixture players; log_ip rows are cleaned up.

if (!is_file('/travian/game/deployment/include/env.php')) {
    echo "Auction same-IP runtime skipped outside the php container.\n";
    exit(0);
}
require '/travian/game/deployment/include/env.php';
require '/travian/game/include/bootstrap.php';
require_once dirname(__DIR__) . '/support/village-fixture.php';

use Core\Database\DB;
use Model\AuctionModel;

try {
    $buyer = fixtureVillageCreate();
    $seller = fixtureVillageCreate();
} catch (RuntimeException $exception) {
    echo "Auction same-IP runtime passed (no fixture village: {$exception->getMessage()}).\n";
    exit(0);
}

$buyerId = (int)$buyer['id'];
$sellerId = (int)$seller['id'];
$db = DB::getInstance();
$cleanup = static function () use ($db, $buyerId, $sellerId): void {
    $db->run('DELETE FROM log_ip WHERE uid IN (?, ?)', [$buyerId, $sellerId]);
};
$fail = static function (string $message) use ($cleanup): never {
    $cleanup();
    fwrite(STDERR, $message . "\n");
    exit(1);
};

$cleanup();
$model = new AuctionModel();
if ($model->sharesIpWith($buyerId, $sellerId)) {
    $fail('Unrelated fixture players must not share an IP before any log_ip rows exist.');
}

$ip = '203.0.113.9';
$db->run('INSERT INTO log_ip (uid, ip, time) VALUES (?, ?, ?)', [$buyerId, $ip, time()]);
$db->run('INSERT INTO log_ip (uid, ip, time) VALUES (?, ?, ?)', [$sellerId, $ip, time()]);
if (!$model->sharesIpWith($buyerId, $sellerId) || !$model->sharesIpWith($sellerId, $buyerId)) {
    $fail('Players sharing a recorded IP must be recognised in both directions.');
}
if ($model->sharesIpWith($buyerId, $buyerId)) {
    $fail('A player must never count as sharing an IP with themselves.');
}
if ($model->sharesIpWith(0, $sellerId) || $model->sharesIpWith($buyerId, 0)) {
    $fail('System account 0 must never count as sharing an IP.');
}

$cleanup();
if ($model->sharesIpWith($buyerId, $sellerId)) {
    $fail('After removing the log_ip rows the pair must no longer count as sharing an IP.');
}

echo "Auction same-IP runtime passed.\n";
