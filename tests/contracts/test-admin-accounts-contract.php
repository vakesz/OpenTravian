<?php

declare(strict_types=1);

use Game\Admin\AdminAccounts;
use Game\Admin\AdminMenu;
use Game\Admin\AdminRoles;

// Two panel roles: the role table covers every page, owners-only pages stay out of a moderator's menu and
// reach, and every admin check goes through AdminAccounts (no hard-coded ids 0 and 2 left in Session).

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
require_once $root . '/game/include/Game/Tribes.php';
require_once $root . '/game/include/Game/Hero/ItemBtype.php';
require_once $root . '/game/include/Game/Hero/ItemType.php';
require_once $root . '/game/include/Game/Admin/AdminRoles.php';
require_once $root . '/game/include/Game/Admin/AdminAccounts.php';
require_once $root . '/game/include/Game/Admin/AdminMenu.php';

function expectAdminAccounts(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

// The table lists every control panel controller and nothing else.
$controllers = [];
foreach (glob($root . '/game/include/admin/include/Controllers/*Ctrl.php') ?: [] as $file) {
    $controllers[] = strtolower(basename($file, 'Ctrl.php'));
}
sort($controllers);
$listed = array_keys(AdminRoles::MINIMUM);
sort($listed);
expectAdminAccounts($controllers === $listed, 'AdminRoles::MINIMUM must list every control panel controller: ' . implode(', ', array_merge(array_diff($controllers, $listed), array_diff($listed, $controllers))));

// Owners: everything. Moderators: the pages listed for them. Unlisted pages: owners only.
foreach (['payments', 'roundReset', 'adminAccounts', 'goldPackageCodeGenerator', 'giftGoldPackageCodeGenerator'] as $action) {
    expectAdminAccounts(AdminRoles::allows('owner', $action) && !AdminRoles::allows('moderator', $action), "$action is for owners only.");
    expectAdminAccounts(AdminRoles::MINIMUM[strtolower($action)] === AdminRoles::OWNER, "$action has its own single line in the role table.");
}
foreach (['editPlayer', 'IPBan', 'backups', 'worldRules', 'adminLog', 'changePassword', 'main'] as $action) {
    expectAdminAccounts(AdminRoles::allows('moderator', $action), "A moderator may open $action.");
}
expectAdminAccounts(AdminRoles::allows('owner', 'aNewPage') && !AdminRoles::allows('moderator', 'aNewPage') && !AdminRoles::allows(null, 'main'), 'An unlisted page needs an owner, and nobody without a role gets in.');

// The menu follows the role.
$context = ['staff' => true, 'gameWorldUrl' => '/', 'preregistration' => true, 'logoutToken' => 't'];
$urls = static function (?string $role) use ($context): array {
    $urls = [];
    foreach (AdminMenu::groups($context + ['role' => $role], true, 'admin.php') as $group) {
        foreach ($group['items'] as [$url]) {
            $urls[] = $url;
        }
    }

    return $urls;
};
$owner = $urls('owner');
$moderator = $urls('moderator');
foreach (['admin.php?action=adminAccounts', 'admin.php?action=payments', 'admin.php?action=roundReset'] as $url) {
    expectAdminAccounts(in_array($url, $owner, true) && !in_array($url, $moderator, true), "$url is in an owner's menu and not in a moderator's.");
}
expectAdminAccounts(in_array('admin.php?action=editPlayer', $owner, true) === in_array('admin.php?action=editPlayer', $moderator, true) && in_array('admin.php?action=backups', $moderator, true), 'A moderator keeps the other pages.');
expectAdminAccounts(count(array_filter($moderator, static fn (string $url): bool => str_starts_with($url, 'admin.php?action=logout'))) === 1, 'Everybody keeps the log-out link.');

// One lookup answers "is this an administrator".
AdminAccounts::useResolver(static fn (int $uid): ?array => match ($uid) {
    7 => ['role' => 'moderator', 'disabled' => false, 'mustChange' => true],
    8 => ['role' => 'owner', 'disabled' => true, 'mustChange' => false],
    9 => ['role' => 'owner', 'disabled' => false, 'mustChange' => false],
    default => null,
});
expectAdminAccounts(AdminAccounts::role(0) === 'owner' && AdminAccounts::role(2) === 'owner' && AdminAccounts::isPanelOnly(0) && !AdminAccounts::isPanelOnly(2), 'Support and Multihunter are built-in owners; only Support has no village.');
expectAdminAccounts(AdminAccounts::role(7) === 'moderator' && AdminAccounts::isAdmin(7) && AdminAccounts::isPanelOnly(7) && AdminAccounts::mustChangePassword(7), 'An extra account takes its role from the table and starts with a temporary password.');
expectAdminAccounts(!AdminAccounts::isAdmin(8) && AdminAccounts::isDisabled(8) && AdminAccounts::role(8) === null, 'A disabled account is not an administrator.');
expectAdminAccounts(!AdminAccounts::isAdmin(1) && !AdminAccounts::isAdmin(5) && !AdminAccounts::isAdmin(500) && !AdminAccounts::isDisabled(5), 'Players and the Natars are never administrators.');
expectAdminAccounts(AdminAccounts::refusal(2, 9, 'remove') !== null && AdminAccounts::refusal(0, 9, 'disable') !== null, 'Built-in accounts cannot be changed.');
expectAdminAccounts(AdminAccounts::refusal(7, 7, 'disable') !== null, 'Nobody changes their own account.');
AdminAccounts::useResolver(null);


echo "Admin accounts contract passed.\n";
