<?php
declare(strict_types=1);

namespace App\Controllers\Admin\DataTransfers;

use PDO;

final class ListController extends DataTransfersBaseController
{
    public function show(): void
    {
        $pdo   = $this->pdo();
        $base  = $this->baseUrl();
        $perAllowed = [10, 25, 50, 100, 200];
        $per = (int)($_GET['per'] ?? 25);
        if (!\in_array($per, $perAllowed, true)) {
            $per = 25;
        }

        $available = $this->availableDates($pdo);
        $lookup = \array_flip($available);
        $selected = null;
        $showAll = false;

        if (isset($_GET['date'])) {
            $raw = (string)$_GET['date'];
            if ($raw === 'all') {
                $showAll = true;
            } elseif (\preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) && isset($lookup[$raw])) {
                $selected = $raw;
            }
        } elseif (!empty($available)) {
            $selected = $available[0];
        }

        $categoryFilter = isset($_GET['category']) ? (string)$_GET['category'] : '';
        if ($categoryFilter !== '' && !isset($this->categoriesMap[$categoryFilter])) {
            $categoryFilter = '';
        }

        $actionsStmt = $pdo->query("SELECT DISTINCT action_type FROM data_transfer_logs ORDER BY action_type ASC");
        $allActions  = $actionsStmt ? (array)$actionsStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        $actionTypes = $categoryFilter !== ''
            ? \array_values(\array_intersect($this->categoriesMap[$categoryFilter], $allActions))
            : $allActions;

        $where  = [];
        $params = [];
        if (!$showAll && $selected !== null) {
            $where[]         = 'DATE(l.created_at) = :date';
            $params[':date'] = $selected;
        }
        if ($categoryFilter !== '') {
            $ph = [];
            foreach ($this->categoriesMap[$categoryFilter] as $idx => $code) {
                $key         = ':cat' . $idx;
                $ph[]        = $key;
                $params[$key]= $code;
            }
            if ($ph) {
                $where[] = 'l.action_type IN (' . \implode(',', $ph) . ')';
            }
        }
        $whereSql = $where ? 'WHERE ' . \implode(' AND ', $where) : '';

        $page = \max(1, (int)($_GET['page'] ?? 1));
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM data_transfer_logs l {$whereSql}");
        $cntStmt->execute($params);
        $totalRows  = (int)$cntStmt->fetchColumn();
        $totalPages = \max(1, (int)\ceil($totalRows / $per));
        $page       = \min($page, $totalPages);
        $offset     = ($page - 1) * $per;

        $stmt = $pdo->prepare("
            SELECT l.id, l.action_type, l.user_id, l.file_path, l.context_json, l.created_at,
                   u.u_name, u.u_email
            FROM data_transfer_logs l
            LEFT JOIN users u ON u.u_id = l.user_id
            {$whereSql}
            ORDER BY l.created_at DESC
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':lim', $per, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $this->actionColumns($row);
        }

        $exportQuery = \http_build_query(\array_filter([
            'date'     => $showAll ? 'all' : $selected,
            'category' => $categoryFilter,
            'per'      => $per,
            'export'   => 'xls',
        ], static fn($v) => $v !== null && $v !== ''));

        $this->render('Admin/DataTransfers', [
            'base'            => $base,
            'selfUrl'         => $this->baseUrlPath(),
            'perAllowed'      => $perAllowed,
            'per'             => $per,
            'page'            => $page,
            'totalRows'       => $totalRows,
            'totalPages'      => $totalPages,
            'rows'            => $rows,
            'actionTypes'     => $actionTypes,
            'availableDates'  => $available,
            'selectedDate'    => $selected,
            'showAllDates'    => $showAll,
            'categoryOptions' => $this->categoryLabels,
            'categoryFilter'  => $categoryFilter,
            'exportUrl'       => $this->baseUrlPath() . ($exportQuery ? '&' . $exportQuery : '&export=xls'),
            'actionLabels'    => $this->actionLabels,
        ]);
    }
}
