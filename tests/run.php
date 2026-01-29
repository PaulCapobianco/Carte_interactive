<?php
declare(strict_types=1);

use App\Support\TokenGuard;

require __DIR__ . '/../vendor/autoload.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "SQLite driver non disponible, tests TokenGuard ignorés\n";
    exit(0);
}

assert_options(ASSERT_ACTIVE, 1);
assert_options(ASSERT_WARNING, 0);
assert_options(ASSERT_BAIL, 1);
assert_options(ASSERT_EXCEPTION, 1);

function assert_true(bool $expr, string $message): void {
    if (!$expr) {
        throw new AssertionError($message);
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    type TEXT,
    token_hash TEXT,
    issued_at TEXT,
    expires_at TEXT,
    attempt_count INTEGER DEFAULT 0,
    max_attempts INTEGER DEFAULT 3,
    locked_at TEXT NULL,
    last_attempt_at TEXT NULL
)');

$pdo->exec("INSERT INTO tokens (user_id, type, token_hash, issued_at, expires_at, attempt_count, max_attempts) VALUES (1, 'password_reset', 'hash', datetime('now'), datetime('now', '+1 day'), 0, 2)");

$state = TokenGuard::state($pdo, 1);
assert_true($state['attempt_count'] === 0, 'Initial attempt_count should be 0');

$state = TokenGuard::registerAttempt($pdo, 1);
assert_true($state['attempt_count'] === 1, 'After first attempt count should be 1');
assert_true(!TokenGuard::isLocked($state), 'Token should not be locked after first attempt');

$state = TokenGuard::registerAttempt($pdo, 1);
assert_true($state['attempt_count'] === 2, 'After second attempt count should be 2');
assert_true(TokenGuard::isLocked($state), 'Token should be locked after reaching max attempts');

echo "TokenGuard tests passed\n";
