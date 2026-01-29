<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Core\Database;
use PDO;

abstract class RegisterBaseController extends BaseController
{
    protected const WINDOW_SECONDS = 900;
    protected const MAX_ATTEMPTS   = 5;

    protected function pdo(): PDO
    {
        return Database::getConnection();
    }

    protected function baseAssets(): string
    {
        return $this->baseUrl();
    }

    protected function makePwdHash(string $pwd): string
    {
        if (\defined('PASSWORD_ARGON2ID')) {
            return \password_hash($pwd, \PASSWORD_ARGON2ID, [
                'memory_cost' => 1 << 17,
                'time_cost'   => 3,
                'threads'     => 2,
            ]);
        }
        return \password_hash($pwd, \PASSWORD_DEFAULT);
    }

    protected function validName(string $s, int $max): bool
    {
        $s = (string)\preg_replace('/\s+/u', ' ', \trim($s));
        if ($s === '' || \mb_strlen($s, 'UTF-8') > $max) {
            return false;
        }
        return (bool)\preg_match('~^[\p{L}\p{M}\'\- ]+$~u', $s);
    }

    protected function isBlocked(): bool
    {
        if (\session_status() !== \PHP_SESSION_ACTIVE) {
            @\session_start();
        }
        $now          = \time();
        $blockedUntil = (int)($_SESSION['reg_blocked_until'] ?? 0);
        if ($blockedUntil > $now) {
            return true;
        }
        $windowStart = (int)($_SESSION['reg_window_start'] ?? 0);
        if ($windowStart === 0 || $now - $windowStart > self::WINDOW_SECONDS) {
            $_SESSION['reg_window_start']  = $now;
            $_SESSION['reg_attempts']      = 0;
            $_SESSION['reg_blocked_until'] = 0;
            return false;
        }
        $attempts = (int)($_SESSION['reg_attempts'] ?? 0);
        return $attempts >= self::MAX_ATTEMPTS;
    }

    protected function bumpAttempt(): void
    {
        if (\session_status() !== \PHP_SESSION_ACTIVE) {
            @\session_start();
        }
        $now         = \time();
        $windowStart = (int)($_SESSION['reg_window_start'] ?? 0);

        if ($windowStart === 0 || $now - $windowStart > self::WINDOW_SECONDS) {
            $_SESSION['reg_window_start']  = $now;
            $_SESSION['reg_attempts']      = 0;
            $_SESSION['reg_blocked_until'] = 0;
        }

        $attempts = (int)($_SESSION['reg_attempts'] ?? 0) + 1;
        $_SESSION['reg_attempts'] = $attempts;

        if ($attempts >= self::MAX_ATTEMPTS) {
            $_SESSION['reg_blocked_until'] = $now + self::WINDOW_SECONDS;
        }
    }

    protected function resetAttempts(): void
    {
        if (\session_status() !== \PHP_SESSION_ACTIVE) {
            @\session_start();
        }
        unset($_SESSION['reg_attempts'], $_SESSION['reg_window_start'], $_SESSION['reg_blocked_until']);
    }
}
