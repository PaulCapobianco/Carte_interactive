<?php
declare(strict_types=1);

namespace App\Controllers\Admin\DataTransfers;

use App\Controllers\Admin\AdminBaseController;
use PDO;

abstract class DataTransfersBaseController extends AdminBaseController
{
    protected array $categoriesMap = [
        'companies' => ['import_excel', 'export_companies'],
        'logs'      => ['export_session_logs', 'export_activity_role'],
        'users'     => ['export_users', 'export_user_audit'],
    ];

    protected array $categoryLabels = [
        'companies' => 'Exports entreprises',
        'logs'      => 'Exports journaux',
        'users'     => 'Gestion utilisateurs',
    ];

    protected array $actionLabels = [
        'import_excel'          => "Import d'entreprises (Excel)",
        'export_companies'      => 'Export des entreprises',
        'export_session_logs'   => 'Export des connexions',
        'export_activity_role'  => "Export du journal des actions",
        'export_users'          => 'Export des utilisateurs',
        'export_user_audit'     => "Export des audits utilisateurs",
    ];

    protected function baseUrlPath(): string
    {
        return $this->baseUrl() . '/index.php?route=/admin/data-transfers';
    }

    protected function availableDates(PDO $pdo): array
    {
        $datesStmt = $pdo->query("SELECT DATE(created_at) AS d FROM data_transfer_logs GROUP BY d ORDER BY d DESC");
        if (!$datesStmt) {
            return [];
        }
        return \array_map(
            static fn(array $r): string => (string)$r['d'],
            $datesStmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    protected function actionColumns(array $row): array
    {
        $createdAt = (string)($row['created_at'] ?? '');
        try {
            $displayTs = (new \DateTimeImmutable($createdAt ?: 'now'))->format('d/m/Y H:i:s');
        } catch (\Throwable) {
            $displayTs = $createdAt;
        }

        $rawContext    = (string)($row['context_json'] ?? '');
        $contextPretty = null;
        if ($rawContext !== '') {
            $decoded = \json_decode($rawContext, true);
            if (\json_last_error() === \JSON_ERROR_NONE && \is_array($decoded)) {
                $contextPretty = \json_encode($decoded, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT);
            }
        }

        return [
            'id'             => (int)$row['id'],
            'action_code'    => (string)$row['action_type'],
            'user_id'        => isset($row['user_id']) ? (int)$row['user_id'] : null,
            'user_name'      => $row['u_name'] ?? null,
            'file'           => (string)($row['file_path'] ?? ''),
            'created_label'  => $displayTs,
            'context_pretty' => $contextPretty,
            'context_raw'    => $rawContext,
        ];
    }
}
