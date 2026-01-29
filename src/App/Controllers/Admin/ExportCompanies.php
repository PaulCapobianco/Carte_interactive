<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\Export\CompanyExportService;
use App\Controllers\Admin\Export\ExportBaseController;
use App\Support\DataTransferLogger;

final class ExportCompanies extends ExportBaseController
{
    public function index(): void
    {
        while (\ob_get_level() > 0) {
            \ob_end_clean();
        }

        $filters = $this->filters();
        $context = $this->exportContext($filters);
        $this->logStart($context);

        $service  = new CompanyExportService();
        $stmt     = $service->buildStatement($this->pdo(), $filters);
        $filename = $service->filename($filters);

        $rowCount = $service->streamXls($stmt, $filename);

        $context['rows']     = $rowCount;
        $context['filename'] = $filename;
        $this->logDone($context);

        DataTransferLogger::log('export_companies', $this->currentUserId(), $filename, [
            'rows'    => $rowCount,
            'filters' => $filters,
        ]);
        exit;
    }
}
