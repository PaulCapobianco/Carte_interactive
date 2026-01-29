<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Typologies;

use App\Controllers\Admin\AdminBaseController;
use App\Security\Auth;
use App\Support\Flash;
use PDO;

abstract class TypologiesBaseController extends AdminBaseController
{
    protected function listUrl(): string
    {
        return $this->baseUrl() . '/index.php?route=/admin/typologies';
    }

    protected function redirectToList(): void
    {
        \header('Location: ' . $this->listUrl());
        exit;
    }

    protected function flash(string $type, string $message): void
    {
        Flash::set($type, $message);
    }

    protected function currentUserId(): int
    {
        $user = Auth::currentUser();
        return (int)($user['id'] ?? 0);
    }

    protected function isValidTypologyName(string $name): bool
    {
        if ($name === '' || \mb_strlen($name) > 80) {
            return false;
        }
        return (bool)\preg_match('/^[\p{L}\p{N} .\'\-]+$/u', $name);
    }

    protected function pdo(): PDO
    {
        return parent::pdo();
    }
}
