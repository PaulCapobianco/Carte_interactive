<?php
declare(strict_types=1);

namespace App\Controllers\Directory;

use PDO;

final class ListController extends DirectoryBaseController
{
    public function index(): void
    {
        $this->requireAuth();

        $pdo        = $this->pdo();
        $base       = $this->baseUrl();
        $repo       = $this->repo($pdo);
        $filters    = $this->filters();
        [$perPage, $page, $perPageOpts] = $this->pagination();
        $offset     = ($page - 1) * $perPage;

        $geoService = $this->geoService($pdo);
        $typologies = $repo->getAllTypologies();
        $parentCompanies = $repo->getAllParentCompanies();
        $deptOptions = $geoService->listDepartments();
        $cities = $geoService->listCities(
            $filters['dept'] !== '' ? $filters['dept'] : null,
            (\ctype_digit($filters['typology']) ? (int)$filters['typology'] : null),
            $filters['q'] !== '' ? $filters['q'] : null
        );

        $filters = $this->validateFilters($filters, $typologies, $parentCompanies);

        [$rows, $totalRows] = $this->fetchRows($pdo, $filters, $perPage, $offset);
        $totalPages = \max(1, (int)\ceil($totalRows / $perPage));
        $page       = \min($page, $totalPages);

        $isAjax = $this->isAjaxRequest();
        if ($isAjax) {
            \header('Content-Type: application/json; charset=utf-8');
            echo \json_encode([
                'rows'        => \array_map([$this, 'sanitizeCompanyRow'], $rows),
                'page'        => $page,
                'totalPages'  => $totalPages,
                'totalRows'   => $totalRows,
                'perPage'     => $perPage,
                'perPageOpts' => $perPageOpts,
                'filters'     => $filters,
                'cities'      => $cities,
                'base'        => $base,
            ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
            return;
        }

        $mk = function (array $overrides = []) use ($perPage, $filters): string {
            $qs = [
                'route'  => '/directory',
                'per'    => $perPage !== 25 ? $perPage : null,
                'typology' => $filters['typology'] ?: null,
                'dept'   => $filters['dept'] ?: null,
                'city'   => $filters['city'] ?: null,
                'parent' => $filters['parent'] ?: null,
                'q'      => $filters['q'] ?: null,
            ];
            $qs = \array_filter($qs, static fn($v) => $v !== null && $v !== '');
            $qs = \array_merge($qs, $overrides);
            return '?' . \http_build_query($qs);
        };

        $this->render('Directory', [
            'base'            => $base,
            'typologies'      => $typologies,
            'parentCompanies' => $parentCompanies,
            'deptOptions'     => $deptOptions,
            'cities'          => $cities,
            'rows'            => $rows,
            'perPage'         => $perPage,
            'perPageOpts'     => $perPageOpts,
            'filterTypology'  => $filters['typology'],
            'filterDept'      => $filters['dept'],
            'filterCity'      => $filters['city'],
            'filterParent'    => $filters['parent'],
            'searchQ'         => $filters['q'],
            'totalRows'       => $totalRows,
            'totalPages'      => $totalPages,
            'page'            => $page,
            'mk'              => $mk,
        ]);
    }

    private function validateFilters(array $filters, array $typologies, array $parentCompanies): array
    {
        $typologyNames = \array_map(
            static fn(array $t): string => \mb_strtolower(\trim($t['typo_name'] ?? ''), 'UTF-8'),
            $typologies
        );
        $validParentIds = \array_map(
            static fn(array $pc): int => (int)$pc['parent_id'],
            $parentCompanies
        );

        if ($filters['typology'] !== '') {
            if (\ctype_digit($filters['typology'])) {
                // ok
            } else {
                $normalizedName = \mb_strtolower($filters['typology'], 'UTF-8');
                if (!\in_array($normalizedName, $typologyNames, true)) {
                    $filters['typology'] = '';
                }
            }
        }

        if ($filters['dept'] !== '') {
            if (!\ctype_digit($filters['dept']) || \strlen($filters['dept']) > 2) {
                $filters['dept'] = '';
            }
        }

        if ($filters['parent'] !== '' && $filters['parent'] !== 'none') {
            if (\ctype_digit($filters['parent'])) {
                $parentId = (int)$filters['parent'];
                $filters['parent'] = \in_array($parentId, $validParentIds, true)
                    ? (string)$parentId
                    : '';
            } else {
                $filters['parent'] = '';
            }
        }

        return $filters;
    }

    private function fetchRows(PDO $pdo, array $filters, int $perPage, int $offset): array
    {
        $where  = [];
        $params = [];

        if ($filters['typology'] !== '') {
            if (\ctype_digit($filters['typology'])) {
                $where[] = 'c.fk_typologie_id = :sid';
                $params[':sid'] = (int)$filters['typology'];
            } else {
                $where[] = 's.typo_name = :sname';
                $params[':sname'] = $filters['typology'];
            }
        }
        if ($filters['dept'] !== '') {
            $d = $filters['dept'];
            if (\ctype_digit($d) && \strlen($d) === 1) {
                $d = '0' . $d;
            }
            $where[] = 'LEFT(c.c_postal_code,2) = :dept';
            $params[':dept'] = $d;
        }
        if ($filters['city'] !== '') {
            $where[] = 'c.c_city = :city';
            $params[':city'] = $filters['city'];
        }
        if ($filters['parent'] !== '') {
            if ($filters['parent'] === 'none') {
                $where[] = 'c.fk_parent_id IS NULL';
            } elseif (\ctype_digit($filters['parent'])) {
                $where[] = 'c.fk_parent_id = :parent';
                $params[':parent'] = (int)$filters['parent'];
            }
        }
        if ($filters['q'] !== '') {
            $where[] = '(c.c_name LIKE :q_name OR c.c_city LIKE :q_city OR s.typo_name LIKE :q_typology OR pc.parent_name LIKE :q_parent)';
            $like = '%' . $filters['q'] . '%';
            $params[':q_name'] = $like;
            $params[':q_city'] = $like;
            $params[':q_typology'] = $like;
            $params[':q_parent'] = $like;
        }

        $sqlBase = " FROM companies c JOIN typologies s ON s.typo_id = c.fk_typologie_id LEFT JOIN parent_companies pc ON pc.parent_id = c.fk_parent_id ";
        if ($where) {
            $sqlBase .= ' WHERE ' . \implode(' AND ', $where);
        }

        $stmtCnt = $pdo->prepare('SELECT COUNT(*) ' . $sqlBase);
        $stmtCnt->execute($params);
        $totalRows = (int)$stmtCnt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT c.c_id, c.c_name, c.c_city, c.c_postal_code, s.typo_name AS typology_name, pc.parent_name
            {$sqlBase}
            ORDER BY c.c_name ASC
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [$rows, $totalRows];
    }

    private function isAjaxRequest(): bool
    {
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        return (($_GET['ajax'] ?? '') === '1') || \str_contains($accept, 'application/json');
    }

    private function sanitizeCompanyRow(array $row): array
    {
        return [
            'c_id'          => (int)($row['c_id'] ?? 0),
            'c_name'        => $this->sanitizePlainText((string)($row['c_name'] ?? ''), 120),
            'c_city'        => $this->sanitizePlainText((string)($row['c_city'] ?? ''), 80),
            'c_postal_code' => $this->sanitizePlainText((string)($row['c_postal_code'] ?? ''), 6),
            'typology_name' => $this->sanitizePlainText((string)($row['typology_name'] ?? ''), 80),
            'parent_name'   => $this->sanitizePlainText((string)($row['parent_name'] ?? ''), 120),
        ];
    }
}
