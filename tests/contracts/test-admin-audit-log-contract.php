<?php

declare(strict_types=1);

use Game\Admin\AuditLog;

$root = dirname(__DIR__, 2);

function failAdminAuditLogContract(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function expectAdminAuditLog(bool $condition, string $message): void
{
    if (!$condition) {
        failAdminAuditLogContract($message);
    }
}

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
require_once dirname(__DIR__, 2) . '/game/include/Game/Admin/AuditLog.php';

// buildWhere: every filter is bound, never concatenated.
[$where, $params] = AuditLog::buildWhere([]);
expectAdminAuditLog($where === '' && $params === [], 'No filters must give no WHERE clause.');

[$where, $params] = AuditLog::buildWhere(['admin' => '2', 'event' => 'editPlayer', 'target' => 'uid=5', 'ip' => '192.168', 'from' => '2026-11-01', 'to' => '2026-11-07']);
expectAdminAuditLog(
    $where === ' WHERE admin_uid = ? AND action = ? AND target LIKE ? AND ip LIKE ? AND time >= ? AND time <= ?'
    && $params[0] === 2 && $params[1] === 'editPlayer' && $params[2] === '%uid=5%' && $params[3] === '192.168%'
    && $params[4] === strtotime('2026-11-01 00:00:00') && $params[5] === strtotime('2026-11-07 23:59:59'),
    'Filters must become bound clauses: ' . $where
);
[$where, $params] = AuditLog::buildWhere(['admin' => 'Multi_hunter', 'target' => "100%' OR 1=1 --"]);
expectAdminAuditLog(
    $where === ' WHERE admin_name LIKE ? AND target LIKE ?'
    && $params[0] === '%Multi\_hunter%' && $params[1] === "%100\\%' OR 1=1 --%" && !str_contains($where, 'OR 1=1'),
    'A name is a LIKE search with wildcards escaped, and values never reach the SQL text.'
);
[$where, $params] = AuditLog::buildWhere(['from' => 'yesterday', 'to' => '2026-13-45x', 'event' => '  ', 'admin' => ['x']]);
expectAdminAuditLog($where === '' && $params === [], 'Malformed dates, blanks and non-string values must be ignored.');

// targetFromRequest and fieldNames: identifying parameters and field names, never values.
$target = AuditLog::targetFromRequest(['section' => 'killHero', 'uid' => '5', 'secret' => 'x', 'page' => '3'], ['kid' => '123', 'name' => 'Some Player', 'password' => 'hunter2']);
expectAdminAuditLog($target === 'uid=5 kid=123 name=Some Player section=killHero', 'The target must hold whitelisted parameters only, got: ' . $target);
expectAdminAuditLog(AuditLog::targetFromRequest(['uid' => str_repeat('9', 60), 'id' => "1\n2"], []) === '', 'Long or multi-line values must be dropped.');
expectAdminAuditLog(AuditLog::targetFromRequest(['uid' => '5'], ['uid' => '7']) === 'uid=7', 'A posted value must win over the query string.');
$fields = AuditLog::fieldNames(['mode' => 'required', 'mpvt_token' => 'abc', 'adminConfirmed' => '1', 'code' => '123456']);
expectAdminAuditLog($fields === 'fields: mode, code' && !str_contains($fields, 'required') && !str_contains($fields, '123456'), 'Only field names, minus the CSRF token, may be logged: ' . $fields);
expectAdminAuditLog(AuditLog::fieldNames([]) === '', 'No fields must give an empty detail.');

expectAdminAuditLog(AuditLog::targetFromRequest([], ['table' => 'movement', 'id' => '12']) === 'id=12 table=movement', 'A requeued task is identified by its table and id.');

echo "Admin audit log contract passed.\n";
