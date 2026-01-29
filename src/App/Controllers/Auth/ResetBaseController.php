<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Core\Database;
use PDO;

abstract class ResetBaseController extends BaseController
{
    protected function pdo(): PDO
    {
        return Database::getConnection();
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

    protected function effectiveIp(): string
    {
        if (\function_exists('client_ip')) {
            $ip = (string)\client_ip();
            if ($ip !== '') {
                return $ip;
            }
        }
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
}
