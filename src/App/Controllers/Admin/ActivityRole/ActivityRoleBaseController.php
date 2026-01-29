<?php
declare(strict_types=1);

namespace App\Controllers\Admin\ActivityRole;

use App\Controllers\Admin\AdminBaseController;
use PDO;

abstract class ActivityRoleBaseController extends AdminBaseController
{
    protected function basePath(): string
    {
        return $this->baseUrl() . '/index.php?route=/admin/activity-role';
    }

    protected function availableDates(PDO $pdo): array
    {
        $stmt = $pdo->query("
            SELECT DATE(created_at) AS d
            FROM logs
            GROUP BY d
            ORDER BY d DESC
        ");
        if ($stmt === false) {
            return [];
        }
        return \array_map(
            static fn(array $r): string => (string)$r['d'],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    protected function humanActionLabel(string $actionType): string
    {
        return match ($actionType) {
            'user_delete' => 'Utilisateur supprimé',
            'role_change' => 'Changement de rôle',
            default => $actionType,
        };
    }
}
