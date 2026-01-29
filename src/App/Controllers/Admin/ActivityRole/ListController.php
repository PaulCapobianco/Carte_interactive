<?php
declare(strict_types=1);

namespace App\Controllers\Admin\ActivityRole;

use PDO;

final class ListController extends ActivityRoleBaseController
{
    public function show(): void
    {
        $pdo        = $this->pdo();
        $base       = $this->baseUrl();
        $available  = $this->availableDates($pdo);
        $lookup     = \array_flip($available);
        $selected   = null;
        $showAll    = false;

        if (isset($_GET['date'])) {
            $raw = (string)$_GET['date'];
            if ($raw === 'all' && !empty($available)) {
                $showAll = true;
            } elseif (\preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) && isset($lookup[$raw])) {
                $selected = $raw;
            }
        } elseif (!empty($available)) {
            $selected = $available[0];
        }
        $hasSelection = $showAll || $selected !== null;

        $perAllowed = [10, 25, 50, 100, 200];
        $per = (int)($_GET['per'] ?? 25);
        if (!\in_array($per, $perAllowed, true)) {
            $per = 25;
        }
        $effectivePer = $showAll ? \min($per, 200) : $per;

        $page       = \max(1, (int)($_GET['page'] ?? 1));
        $totalRows  = 0;
        $totalPages = 1;
        $logs       = [];

        $whereClause = '';
        if (!$showAll && $selected !== null) {
            $whereClause = 'WHERE DATE(l.created_at) = :d';
        }

        if ($hasSelection) {
            $totalRows = $this->countRows($pdo, $showAll, $selected);
            $totalPages = \max(1, (int)\ceil($totalRows / $effectivePer));
            $page       = \min($page, $totalPages);
            $offset     = ($page - 1) * $effectivePer;

            $stmt = $pdo->prepare("
                SELECT 
                  l.log_id, 
                  l.action_type, 
                  l.actor_user_id, 
                  l.target_user_id, 
                  l.old_role, 
                  l.new_role, 
                  l.ip_address, 
                  l.created_at,
                  a.u_name  AS actor_name,
                  a.u_email AS actor_email,
                  COALESCE(t.u_name, l.target_name) AS target_name,
                  t.u_email AS target_email
                FROM logs l
                LEFT JOIN users a ON l.actor_user_id = a.u_id
                LEFT JOIN users t ON l.target_user_id = t.u_id
                $whereClause
                ORDER BY l.created_at DESC
                LIMIT :lim OFFSET :off
            ");
            if (!$showAll && $selected !== null) {
                $stmt->bindValue(':d', $selected, PDO::PARAM_STR);
            }
            $stmt->bindValue(':lim', $effectivePer, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($logs as &$log) {
                $log['action_label'] = $this->humanActionLabel((string)$log['action_type']);
            }
            unset($log);
        }

        $this->render('Admin/ActivityRole', [
            'base'           => $base,
            'selfUrl'        => $this->basePath(),
            'routePath'      => '/admin/activity-role',
            'availableDates' => $available,
            'selectedDate'   => $selected,
            'hasSelection'   => $hasSelection,
            'showAllDates'   => $showAll,
            'perAllowed'     => $perAllowed,
            'per'            => $per,
            'page'           => $page,
            'totalRows'      => $totalRows,
            'totalPages'     => $totalPages,
            'logs'           => $logs,
        ]);
    }

    private function countRows(PDO $pdo, bool $showAll, ?string $date): int
    {
        if ($showAll) {
            return (int)$pdo->query("SELECT COUNT(*) FROM logs")->fetchColumn();
        }
        if ($date === null) {
            return 0;
        }
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM logs WHERE DATE(created_at) = :d");
        $cnt->execute([':d' => $date]);
        return (int)$cnt->fetchColumn();
    }
}
