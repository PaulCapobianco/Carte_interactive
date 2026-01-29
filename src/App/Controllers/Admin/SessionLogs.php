<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\SessionLogs\ExportService;
use App\Controllers\Admin\SessionLogs\ListController;
use App\Controllers\Admin\SessionLogs\SessionLogsBaseController;

final class SessionLogs extends SessionLogsBaseController
{
    public function index(): void
    {
        if (isset($_GET['export']) && $_GET['export'] === 'xls') {
            $this->handleExport();
            return;
        }

        (new ListController())->show();
    }

    private function handleExport(): void
    {
        $pdo       = $this->pdo();
        $available = $this->availableDates($pdo);
        $lookup    = \array_flip($available);

        $showAll = false;
        $selected = null;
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
        if (!$showAll && $selected === null) {
            $this->redirectBack();
        }

        (new ExportService())->stream($pdo, $showAll, $selected, $this->timezone);
    }

    private function redirectBack(): void
    {
        \header('Location: ' . $this->baseUrlPath());
        exit;
    }
}
