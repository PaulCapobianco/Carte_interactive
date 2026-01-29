<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Export;

use PDO;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;

final class CompanyExportService
{
    public function buildStatement(PDO $pdo, array $filters): \PDOStatement
    {
        $where  = [];
        $params = [];

        if ($filters['typology'] !== '' && \ctype_digit($filters['typology']) && (int)$filters['typology'] > 0) {
            $where[]  = 'c.fk_typologie_id = ?';
            $params[] = (int)$filters['typology'];
        }
        if ($filters['search'] !== '') {
            $where[]  = '(c.c_name LIKE ? OR COALESCE(pc.parent_name, c.c_parent_name) LIKE ?)';
            $params[] = '%' . $filters['search'] . '%';
            $params[] = '%' . $filters['search'] . '%';
        }
        if ($filters['city'] !== '') {
            $where[]  = 'c.c_city LIKE ?';
            $params[] = '%' . $filters['city'] . '%';
        }
        if ($filters['parent'] !== '') {
            if ($filters['parent'] === 'none') {
                $where[] = 'c.fk_parent_id IS NULL';
            } elseif (\ctype_digit($filters['parent']) && (int)$filters['parent'] > 0) {
                $where[]  = 'c.fk_parent_id = ?';
                $params[] = (int)$filters['parent'];
            }
        }
        if ($filters['dept'] !== '') {
            $dept2 = $filters['dept'];
            if (\ctype_digit($dept2) && \strlen($dept2) === 1) {
                $dept2 = '0' . $dept2;
            }
            $where[]  = 'LEFT(c.c_postal_code, 2) = ?';
            $params[] = $dept2;
        }
        if ($filters['only_geocoded']) {
            $where[] = 'c.c_latitude IS NOT NULL AND c.c_longitude IS NOT NULL';
        }

        $subFirst = "
          SELECT t.fk_c_id,
                 t.co_full_name   AS first_name,
                 t.co_email       AS first_email,
                 t.co_phone       AS first_phone
          FROM contacts t
          JOIN (
            SELECT fk_c_id, MIN(co_id) AS min_id
            FROM contacts
            GROUP BY fk_c_id
          ) x ON x.fk_c_id = t.fk_c_id AND x.min_id = t.co_id
        ";

        $sql = "
          SELECT
            c.c_id,
            s.typo_name,
            c.c_activity,
            c.c_name,
            COALESCE(pc.parent_name, c.c_parent_name) AS parent_name,
            c.c_adress,
            c.c_postal_code,
            c.c_city,
            c.c_phone,
            c.c_email,
            c.c_commercials,
            c.c_reverse_rate,
            c.c_is_managed,
            c.c_nb_spots,
            c.c_website,
            c.c_notes,
            c.c_latitude,
            c.c_longitude,
            f.first_name,
            f.first_email,
            f.first_phone
          FROM companies c
          JOIN typologies s ON s.typo_id = c.fk_typologie_id
          LEFT JOIN parent_companies pc ON pc.parent_id = c.fk_parent_id
          LEFT JOIN ($subFirst) AS f ON f.fk_c_id = c.c_id
        ";

        if ($where) {
            $sql .= ' WHERE ' . \implode(' AND ', $where);
        }
        $sql .= ' ORDER BY c.c_name';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function streamXls(\PDOStatement $stmt, string $filename): int
    {
        \header('Content-Type: application/vnd.ms-excel');
        \header('Content-Disposition: attachment; filename="' . $filename . '"');
        \header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        \header('Pragma: no-cache');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Entreprises');

        $headers = [
            'ID','TYPE','ACTIVITE','NOM','MAISON_MERE','ADRESSE','CODE_POSTAL','VILLE','TELEPHONE',
            'EMAIL','COMMERCIAUX','TAUX_REVERSEMENT','CENTRE_EN_GESTION','NB_EMPLACEMENTS',
            'SITE_INTERNET','NOTES','LATITUDE','LONGITUDE','CONTACT_NOM','CONTACT_EMAIL','CONTACT_TELEPHONE',
        ];
        $sheet->fromArray($headers, null, 'A1');

        $rowIndex = 2;
        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $sheet->fromArray([
                (string)($r['c_id'] ?? ''),
                (string)($r['typo_name'] ?? ''),
                (string)($r['c_activity'] ?? ''),
                (string)($r['c_name'] ?? ''),
                (string)($r['parent_name'] ?? ''),
                (string)($r['c_adress'] ?? ''),
                (string)($r['c_postal_code'] ?? ''),
                (string)($r['c_city'] ?? ''),
                (string)($r['c_phone'] ?? ''),
                (string)($r['c_email'] ?? ''),
                (string)($r['c_commercials'] ?? ''),
                (string)($r['c_reverse_rate'] ?? ''),
                (string)($r['c_is_managed'] ?? ''),
                (string)($r['c_nb_spots'] ?? ''),
                (string)($r['c_website'] ?? ''),
                (string)($r['c_notes'] ?? ''),
                (string)($r['c_latitude'] ?? ''),
                (string)($r['c_longitude'] ?? ''),
                (string)($r['first_name'] ?? ''),
                (string)($r['first_email'] ?? ''),
                (string)($r['first_phone'] ?? ''),
            ], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        foreach (range('A', $sheet->getHighestColumn()) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xls($spreadsheet);
        $writer->save('php://output');

        return max(0, $rowIndex - 2);
    }

    public function filename(array $filters): string
    {
        $suffix = [];
        if ($filters['only_geocoded']) { $suffix[] = 'geocoded'; }
        if ($filters['typology'])      { $suffix[] = 'type' . $filters['typology']; }
        if ($filters['search'] !== '') { $suffix[] = 'q'; }
        if ($filters['city']   !== '') { $suffix[] = 'city'; }
        if ($filters['dept']   !== '') {
            $dept = $filters['dept'];
            if (\ctype_digit($dept) && \strlen($dept) === 1) {
                $dept = '0' . $dept;
            }
            $suffix[] = 'dept' . $dept;
        }
        if ($filters['parent'] !== '') {
            $suffix[] = 'parent' . $filters['parent'];
        }

        return 'export_companies'
             . ($suffix ? '_' . \implode('_', $suffix) : '')
             . '_' . \date('Y-m-d_H-i-s') . '.xls';
    }
}
