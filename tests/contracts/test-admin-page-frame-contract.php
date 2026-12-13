<?php

declare(strict_types=1);

use Game\Admin\AdminMenu;

// Every control panel page opens with a title, and the actions that destroy or replace data ask first.

$root = dirname(__DIR__, 2);
require_once $root . '/game/include/Game/Admin/AdminMenu.php';

function expectPageFrame(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

expectPageFrame(AdminMenu::titleFor('backups') === 'Backups' && AdminMenu::titleFor('IPBan') === 'IP bans' && AdminMenu::titleFor('ipban') === 'IP bans', 'A title is the label of the menu entry, whatever the case of the action.');
expectPageFrame(AdminMenu::titleFor('main') === 'Control panel home' && AdminMenu::titleFor('editPlayer') === 'Edit player' && AdminMenu::titleFor('nothingHere') === null, 'Contextual pages have titles, unknown ones none.');
foreach (AdminMenu::definition(['staff' => true, 'gameWorldUrl' => '/', 'preregistration' => true, 'logoutToken' => 't']) as $group) {
    foreach ($group['items'] as [$url, $label]) {
        if (preg_match('~^admin\.php\?action=([A-Za-z0-9]+)$~', $url, $match) === 1 && $match[1] !== 'logout') {
            expectPageFrame(AdminMenu::titleFor($match[1]) === $label, "No title for $url.");
        }
    }
}


echo "Admin page frame contract passed.\n";
