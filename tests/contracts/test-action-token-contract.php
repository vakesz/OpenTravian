<?php

declare(strict_types=1);

// One stable session token replaces the rotating per-village checker; double submits are
// handled by Session::claimAction(), and no code may compare the token with ==.

function failActionToken(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string)file_get_contents($root . '/' . $path);

foreach (['game/include/Core/Village.php', 'database/world.sql', 'game/include/config.php'] as $file) {
    $source = $read($file);
    if (stripos($source, 'checker') !== false && $file !== 'game/include/config.php') {
        failActionToken("$file must not keep the per-village checker.");
    }
    if (str_contains($source, 'useSessionCheckerInsteadOfDB')) {
        failActionToken("$file must not keep the useSessionCheckerInsteadOfDB switch.");
    }
}

$session = $read('game/include/Core/Session.php');
foreach ([
    'private static function sessionToken(): string',
    'bin2hex(random_bytes(16))',
    'public static function claimAction(',
    'public static function claimRequest(): bool',
    'hash_equals(self::sessionToken(), trim($submitted))',
] as $needle) {
    if (!str_contains($session, $needle)) {
        failActionToken("Session must keep: $needle");
    }
}
if (str_contains($session, 'changeChecker') || str_contains($session, "'logout_token'")) {
    failActionToken('Session must not rotate the checker or keep a second logout token.');
}

echo "Action token contract passed.\n";
