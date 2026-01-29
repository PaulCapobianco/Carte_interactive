<?php
declare(strict_types=1);

namespace App\Controllers\Admin\DataTransfers;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PDO;

final class ExportService extends DataTransfersBaseController
{
    public function stream(array $filters): void
    {
        $pdo = $this->pdo();
        $where  = [];
        $params = [];
        if (!$filters['show_all'] && $filters['date'] !== null) {
            $where[] = 'DATE(l.created_at) = :date';
            $params[':date'] = $filters['date'];
        }
        if ($filters['category'] !== '' && isset($this->categoriesMap[$filters['category']])) {
            $ph = [];
            foreach ($this->categoriesMap[$filters['category']] as $idx => $code) {
                $key = ':cat' . $idx;
                $ph[] = $key;
                $params[$key] = $code;
            }
            if ($ph) {
                $where[] = 'l.action_type IN (' . \implode(',', $ph) . ')';
            }
        }
        $whereSql = $where ? 'WHERE ' . \implode(' AND ', $where) : '';

        $stmt = $pdo->prepare("
            SELECT l.created_at, l.action_type, l.file_path, l.context_json,
                   u.u_name, u.u_email, l.user_id
            FROM data_transfer_logs l
            LEFT JOIN users u ON u.u_id = l.user_id
            {$whereSql}
            ORDER BY l.created_at DESC
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        while (\ob_get_level() > 0) {
            \ob_end_clean();
        }

        $filename = 'data_transfers_' . ($filters['show_all'] ? 'all' : ($filters['date'] ?? 'none')) . '.xls';
        \header('Content-Type: application/vnd.ms-excel');
        \header('Content-Disposition: attachment; filename="' . $filename . '"');
        \header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        \header('Pragma: no-cache');
        \header('Expires: 0');

        $sheet = new Spreadsheet();
        $ws    = $sheet->getActiveSheet();
        $ws->setTitle('Transferts');
        $ws->fromArray(['Horodatage', 'Action', 'Utilisateur', 'Fichier', 'Détails (JSON)'], null, 'A1');

        $rowIndex = 2;
        foreach ($rows as $row) {
            $ts = (string)($row['created_at'] ?? '');
            try {
                $ts = (new \DateTimeImmutable($ts ?: 'now'))->format('d/m/Y H:i:s');
            } catch (\Throwable) {
                // keep raw
            }

            $userLabel = 'Système';
            if (!empty($row['user_id'])) {
                $userLabel = '#' . (int)$row['user_id'];
                if (!empty($row['u_name'])) {
                    $userLabel .= ' — ' . (string)$row['u_name'];
                }
            }

            $ws->fromArray([
                $ts,
                (string)($row['action_type'] ?? ''),
                $userLabel,
                (string)($row['file_path'] ?? ''),
                (string)($row['context_json'] ?? ''),
            ], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        foreach (range('A', $ws->getHighestColumn()) as $col) {
            $ws->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xls($sheet);
        $writer->save('php://output');
        exit;
    }

}
