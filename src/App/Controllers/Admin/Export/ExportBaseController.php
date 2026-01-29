<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Export;

use App\Controllers\Admin\AdminBaseController;
use App\Security\Auth;
use App\Support\SecurityLog;

abstract class ExportBaseController extends AdminBaseController
{
    protected function filters(): array
    {
        return [
            'only_geocoded' => isset($_GET['only_geocoded']) && $_GET['only_geocoded'] === '1',
            'typology'      => \trim((string)($_GET['typology'] ?? '')),
            'search'        => \trim((string)($_GET['q'] ?? '')),
            'city'          => \trim((string)($_GET['city'] ?? '')),
            'dept'          => \trim((string)($_GET['dept'] ?? '')),
            'parent'        => \trim((string)($_GET['parent'] ?? '')),
        ];
    }

    protected function exportContext(array $filters): array
    {
        $exportUser = Auth::currentUser() ?? [];
        return [
            'user_id'    => $this->currentUserId(),
            'user_email' => $exportUser['email'] ?? ($exportUser['u_email'] ?? null),
            'ip'         => \function_exists('client_ip') ? \client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'filters'    => $filters,
        ];
    }

    protected function logStart(array $context): void
    {
        SecurityLog::write('ADMIN_EXPORT_START', $context);
    }

    protected function logDone(array $context): void
    {
        SecurityLog::write('ADMIN_EXPORT_DONE', $context);
    }
}
