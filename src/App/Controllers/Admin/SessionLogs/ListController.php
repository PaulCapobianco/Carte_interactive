<?php
declare(strict_types=1);

namespace App\Controllers\Admin\SessionLogs;

use PDO;

final class ListController extends SessionLogsBaseController
{
    public function show(): void
    {
        $pdo        = $this->pdo();
        $available  = $this->availableDates($pdo);
        $lookup     = \array_flip($available);
        $showAll    = false;
        $selected   = null;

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
        $page = \max(1, (int)($_GET['page'] ?? 1));
        $effectivePer = $showAll ? \min($per, 200) : $per;

        $totalRows = 0;
        $totalPages = 1;
        $rows = [];

        if ($hasSelection) {
            $totalRows = $showAll
                ? (int)$pdo->query("SELECT COUNT(*) FROM auth_activity")->fetchColumn()
                : $this->countByDate($pdo, $selected);

            $totalPages = \max(1, (int)\ceil($totalRows / $effectivePer));
            $page       = \min($page, $totalPages);
            $offset     = ($page - 1) * $effectivePer;

            $rows = $this->fetchRows($pdo, $showAll, $selected, $effectivePer, $offset);
        }

        $this->render('Admin/SessionLogs', [
            'base'           => $this->baseUrl(),
            'selfUrl'        => $this->baseUrlPath(),
            'availableDates' => $available,
            'selectedDate'   => $selected,
            'showAllDates'   => $showAll,
            'hasSelection'   => $hasSelection,
            'perAllowed'     => $perAllowed,
            'per'            => $per,
            'page'           => $page,
            'totalRows'      => $totalRows,
            'totalPages'     => $totalPages,
            'rows'           => $rows,
        ]);
    }

    private function countByDate(PDO $pdo, ?string $date): int
    {
        if ($date === null) {
            return 0;
        }
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM auth_activity WHERE DATE(created_at) = :d");
        $cnt->execute([':d' => $date]);
        return (int)$cnt->fetchColumn();
    }

    private function fetchRows(PDO $pdo, bool $showAll, ?string $selected, int $limit, int $offset): array
    {
        $stmt = $pdo->prepare("
            SELECT event_type, user_id, label, email, ip_address, user_agent, created_at
            FROM auth_activity
            " . ($showAll ? '' : 'WHERE DATE(created_at) = :d') . "
            ORDER BY created_at DESC
            LIMIT :lim OFFSET :off
        ");
        if (!$showAll && $selected !== null) {
            $stmt->bindValue(':d', $selected, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $this->transformRow($row);
        }
        return $rows;
    }
}
