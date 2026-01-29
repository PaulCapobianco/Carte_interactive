<?php
declare(strict_types=1);

namespace App\Controllers\Admin\ActivityRole;

use App\Security\Auth;
use App\Support\DataTransferLogger;
use App\Support\SecurityLog;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PDO;

final class ExportService
{
    public function stream(PDO $pdo, bool $showAll, ?string $selected, ActivityRoleBaseController $base): void
    {
        $whereClause = !$showAll && $selected !== null ? 'WHERE DATE(created_at) = :d' : '';
        $stmt = $pdo->prepare("
            SELECT 
              l.created_at,
              l.action_type,
              a.u_name  AS actor_name,
              a.u_email AS actor_email,
              COALESCE(t.u_name, l.target_name)  AS target_name,
              t.u_email AS target_email,
              l.old_role,
              l.new_role,
              l.ip_address
            FROM logs l
            LEFT JOIN users a ON l.actor_user_id = a.u_id
            LEFT JOIN users t ON l.target_user_id = t.u_id
            $whereClause
            ORDER BY l.created_at DESC
        ");
        if (!$showAll && $selected !== null) {
            $stmt->bindValue(':d', $selected, PDO::PARAM_STR);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        while (\ob_get_level() > 0) {
            \ob_end_clean();
        }

        $filename = 'admin_logs_' . ($showAll ? 'all' : $selected) . '.xls';
        \header('Content-Type: application/vnd.ms-excel');
        \header('Content-Disposition: attachment; filename="' . $filename . '"');
        \header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        \header('Pragma: no-cache');
        \header('Expires: 0');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Journal');
        $sheet->fromArray(['Horodatage', 'Action', 'Effectué par', 'Utilisateur ciblé', 'Ancien rôle', 'Nouveau rôle', 'IP'], null, 'A1');

        $rowIndex = 2;
        foreach ($rows as $r) {
            $sheet->fromArray([
                (string)$r['created_at'],
                $base->humanActionLabel((string)$r['action_type']),
                (string)($r['actor_name'] ?? ''),
                (string)($r['target_name'] ?? ''),
                (string)($r['old_role'] ?? '-'),
                (string)($r['new_role'] ?? '-'),
                (string)($r['ip_address'] ?? ''),
            ], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        foreach (range('A', $sheet->getHighestColumn()) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xls($spreadsheet);
        $writer->save('php://output');

        $actor = Auth::currentUser();
        $actorId = isset($actor['id']) ? (int)$actor['id'] : null;
        $actorMail = $actor['email'] ?? $actor['u_email'] ?? null;

        $context = [
            'date'      => $showAll ? 'all' : $selected,
            'rows'      => \count($rows),
            'show_all'  => $showAll,
            'ip'        => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_id'   => $actorId,
            'user_mail' => $actorMail,
        ];
        SecurityLog::write('ADMIN_EXPORT_ACTIVITY_ROLE', $context);
        DataTransferLogger::log('export_activity_role', $actorId, $filename, [
            'rows'     => $context['rows'],
            'date'     => $context['date'],
            'show_all' => $showAll,
        ]);
        exit;
    }
}
