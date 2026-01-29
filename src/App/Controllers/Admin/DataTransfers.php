<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\DataTransfers\DataTransfersBaseController;
use App\Controllers\Admin\DataTransfers\ExportService;
use App\Controllers\Admin\DataTransfers\ListController;

final class DataTransfers extends DataTransfersBaseController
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
        $filters = [
            'date'     => $_GET['date'] ?? null,
            'show_all' => isset($_GET['date']) && $_GET['date'] === 'all',
            'category' => $_GET['category'] ?? '',
        ];
        if ($filters['show_all']) {
            $filters['date'] = null;
        }

        (new ExportService())->stream($filters);
    }
}
