<?php
declare(strict_types=1);

namespace App\Controllers\Admin\SessionLogs;

use App\Security\Auth;
use App\Support\DataTransferLogger;
use App\Support\SecurityLog;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PDO;

final class ExportService
{
    public function stream(PDO $pdo, bool $showAll, ?string $date, \DateTimeZone $tz): void
    {
        $sql = "
            SELECT event_type, user_id, label, email, ip_address, user_agent, created_at
            FROM auth_activity
            " . ($showAll ? '' : 'WHERE DATE(created_at) = :d') . "
            ORDER BY created_at DESC
        ";
        $stmt = $pdo->prepare($sql);
        if (!$showAll && $date !== null) {
            $stmt->execute([':d' => $date]);
        } else {
            $stmt->execute();
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        while (\ob_get_level() > 0) {
            \ob_end_clean();
        }

        $filename = 'session_logs_' . ($showAll ? 'all' : $date) . '.xls';
        \header('Content-Type: application/vnd.ms-excel');
        \header('Content-Disposition: attachment; filename="' . $filename . '"');
        \header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        \header('Pragma: no-cache');
        \header('Expires: 0');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sessions');
        $sheet->fromArray(['Horodatage (Europe/Paris)', 'Type', 'Utilisateur', 'Adresse IP'], null, 'A1');

        $rowIndex = 2;
        foreach ($rows as $row) {
            $dt = new DateTimeImmutable((string)$row['created_at'], $tz);
            $typeLabel = $this->humanEventType((string)$row['event_type']);
            $userLabel = $this->resolveUserLabel($row);
            $ip = $row['ip_address'] !== null && $row['ip_address'] !== ''
                ? (string)$row['ip_address']
                : '—';
            $sheet->fromArray([$dt->format('d/m/Y H:i:s'), $typeLabel, $userLabel, $ip], null, 'A' . $rowIndex);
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
        $exportCtx = [
            'date'      => $showAll ? 'all' : $date,
            'rows'      => \count($rows),
            'show_all'  => $showAll,
            'ip'        => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_id'   => $actorId,
            'user_mail' => $actorMail,
        ];
        SecurityLog::write('ADMIN_EXPORT_SESSION_LOGS', $exportCtx);
        DataTransferLogger::log('export_session_logs', $actorId, $filename, [
            'rows'     => $exportCtx['rows'],
            'date'     => $exportCtx['date'],
            'show_all' => $showAll,
        ]);
        exit;
    }

    private function humanEventType(string $eventType): string
    {
        return match ($eventType) {
            'login_success'   => 'Connexion réussie',
            'logout'          => 'Déconnexion',
            'session_expired' => 'Session expirée',
            'login_failure'   => 'Échec de connexion',
            default           => $eventType,
        };
    }

    private function resolveUserLabel(array $row): string
    {
        if (!empty($row['label'])) {
            $clean = \preg_replace('/\s*[\(<]?\s*[^\s@]+@[^\s@]+\.[^\s@]+[\)>]?\s*/', ' ', (string)$row['label']);
            if ($clean !== null) {
                $clean = \trim($clean);
            }
            if ($clean !== '') {
                return $clean;
            }
        }
        if (!empty($row['user_id'])) {
            return 'Utilisateur #' . (int)$row['user_id'];
        }
        return 'Inconnu';
    }
}
