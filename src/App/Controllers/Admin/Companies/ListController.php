<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Companies;

use App\Repository\CompanyRepository;
use App\Security\Auth;
use App\Service\GeoService;
use App\Support\Flash;
use PDO;

final class ListController extends CompaniesBaseController
{
    public function show(): void
    {
        $pdo          = $this->pdo();
        $companyRepo  = new CompanyRepository($pdo);
        $base         = $this->baseUrl();
        $selfUrl      = $this->listUrl();
        $exportUrlBase = $base . '/index.php';
        $csrfToken    = Auth::csrfToken();

        $typologies = $pdo->query("SELECT typo_id, typo_name FROM typologies ORDER BY typo_name")
                          ->fetchAll(PDO::FETCH_ASSOC);
        $parentCompaniesList = $companyRepo->getAllParentCompanies();

        $filter_typology = isset($_GET['typology']) ? \trim((string)$_GET['typology']) : '';
        $filter_dept     = isset($_GET['dept'])     ? \trim((string)$_GET['dept'])     : '';
        $filter_city     = isset($_GET['city'])     ? \trim((string)$_GET['city'])     : '';
        $search_q        = isset($_GET['q'])        ? \trim((string)$_GET['q'])        : '';
        $filter_parent   = isset($_GET['parent'])   ? \trim((string)$_GET['parent'])   : '';

        $per_page = \max(1, \min(200, (int)($_GET['per'] ?? 25)));
        $page     = \max(1, (int)($_GET['page'] ?? 1));
        $offset   = ($page - 1) * $per_page;

        $view = (($_GET['view'] ?? 'compact') === 'full') ? 'full' : 'compact';
        $editId = isset($_GET['edit']) && \ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;

        $geoService  = new GeoService($pdo);
        $deptOptions = $geoService->listDepartments();
        $cities      = $geoService->listCities(
            $filter_dept !== '' ? $filter_dept : null,
            \ctype_digit($filter_typology) ? (int)$filter_typology : null,
            $search_q !== '' ? $search_q : null
        );

        $error = Flash::get('error') ?? '';
        $ok    = Flash::get('ok') ?? '';

        $parentNames     = $companyRepo->getDistinctParentNames();
        $commercialsList = $companyRepo->getDistinctCommercials();

        if ($editId > 0) {
            $this->renderEditView(
                $editId,
                $typologies,
                $parentNames,
                $commercialsList,
                $csrfToken,
                $error,
                $ok
            );
            return;
        }

        [$rows, $total_pages, $page] = $this->buildListing(
            $filter_typology,
            $filter_dept,
            $filter_city,
            $filter_parent,
            $search_q,
            $per_page,
            $page,
            $offset
        );

        $query_for_export = \http_build_query(\array_filter([
            'route'    => '/admin/export-companies',
            'typology' => ($filter_typology !== '' ? $filter_typology : null),
            'dept'     => ($filter_dept   !== '' ? $filter_dept   : null),
            'city'     => ($filter_city   !== '' ? $filter_city   : null),
            'parent'   => ($filter_parent !== '' ? $filter_parent : null),
            'q'        => ($search_q      !== '' ? $search_q      : null),
        ]));

        $this->render('Admin/Companies', [
            'base'                => $base,
            'selfUrl'             => $selfUrl,
            'exportUrlBase'       => $exportUrlBase,
            'csrfToken'           => $csrfToken,
            'error'               => $error,
            'ok'                  => $ok,
            'typologies'          => $typologies,
            'filter_typology'     => $filter_typology,
            'filter_dept'         => $filter_dept,
            'filter_city'         => $filter_city,
            'filter_parent'       => $filter_parent,
            'search_q'            => $search_q,
            'per_page'            => $per_page,
            'page'                => $page,
            'total_pages'         => $total_pages,
            'rows'                => $rows,
            'deptOptions'         => $deptOptions,
            'cities'              => $cities,
            'query_for_export'    => $query_for_export,
            'view'                => $view,
            'parentNames'         => $parentNames,
            'parentCompaniesList' => $parentCompaniesList,
            'commercialsList'     => $commercialsList,
        ]);
    }

    private function renderEditView(
        int $editId,
        array $typologies,
        array $parentNames,
        array $commercialsList,
        string $csrfToken,
        string $error,
        string $ok
    ): void {
        $pdo = $this->pdo();
        $base = $this->baseUrl();

        $stmt = $pdo->prepare("
          SELECT c_id, c_name, fk_typologie_id,
                 c_adress, c_city, c_postal_code,
                 c_phone, c_email, c_website,
                 c_latitude, c_longitude, c_notes,
                 c_activity, c_parent_name, c_commercials,
                 c_reverse_rate, c_is_managed, c_nb_spots
          FROM companies
          WHERE c_id = ?
          LIMIT 1
        ");
        $stmt->execute([$editId]);
        $company = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$company) {
            Flash::set('error', 'Entreprise introuvable.');
            $this->redirectWithFilters($this->listUrl());
        }

        $stmtCo = $pdo->prepare("
          SELECT co_id, co_full_name, co_email, co_phone
          FROM contacts
          WHERE fk_c_id = ?
          ORDER BY co_full_name
        ");
        $stmtCo->execute([$editId]);
        $contacts = $stmtCo->fetchAll(PDO::FETCH_ASSOC);

        $this->render('Admin/CompanyEdit', [
            'base'             => $base,
            'company'          => $company,
            'typologies'       => $typologies,
            'contacts'         => $contacts,
            'error'            => $error,
            'ok'               => $ok,
            'csrfToken'        => $csrfToken,
            'parentNames'      => $parentNames,
            'commercialsList'  => $commercialsList,
        ]);
    }

    /**
     * @return array{0:array<array<string,mixed>>,1:int,2:int}
     */
    private function buildListing(
        string $filter_typology,
        string $filter_dept,
        string $filter_city,
        string $filter_parent,
        string $search_q,
        int $per_page,
        int $page,
        int $offset
    ): array {
        $pdo = $this->pdo();
        $where  = [];
        $params = [];

        if ($filter_typology !== '' && \ctype_digit($filter_typology) && (int)$filter_typology > 0) {
            $where[]  = 'c.fk_typologie_id = ?';
            $params[] = (int)$filter_typology;
        }
        if ($search_q !== '') {
            $where[]  = '(c.c_name LIKE ? OR c.c_city LIKE ? OR s.typo_name LIKE ? OR COALESCE(pc.parent_name, c.c_parent_name) LIKE ?)';
            for ($i = 0; $i < 4; $i++) {
                $params[] = '%' . $search_q . '%';
            }
        }
        if ($filter_city !== '') {
            $where[]  = 'c.c_city LIKE ?';
            $params[] = '%' . $filter_city . '%';
        }
        if ($filter_parent !== '') {
            if ($filter_parent === 'none') {
                $where[] = 'c.fk_parent_id IS NULL';
            } elseif (\ctype_digit($filter_parent) && (int)$filter_parent > 0) {
                $where[]  = 'c.fk_parent_id = ?';
                $params[] = (int)$filter_parent;
            }
        }
        if ($filter_dept !== '') {
            $dept2 = \ctype_digit($filter_dept) && \strlen($filter_dept) === 1
                ? '0' . $filter_dept
                : $filter_dept;
            $where[]  = 'LEFT(c.c_postal_code, 2) = ?';
            $params[] = $dept2;
        }

        $sql_count = "SELECT COUNT(*) FROM companies c
                      JOIN typologies s ON s.typo_id = c.fk_typologie_id
                      LEFT JOIN parent_companies pc ON pc.parent_id = c.fk_parent_id";
        if ($where) {
            $sql_count .= ' WHERE ' . \implode(' AND ', $where);
        }
        $stmt_cnt = $pdo->prepare($sql_count);
        $stmt_cnt->execute($params);
        $total_rows  = (int)$stmt_cnt->fetchColumn();
        $total_pages = \max(1, (int)\ceil($total_rows / $per_page));
        $page        = \min($page, $total_pages);
        $offset      = ($page - 1) * $per_page;

        $sql = "SELECT
                  c.c_id, c.c_name, c.c_adress, c.c_city, c.c_postal_code,
                  c.c_phone, c.c_email, c.c_website, c.c_latitude, c.c_longitude, c.c_notes,
                  s.typo_name AS typology,
                  COALESCE(pc.parent_name, c.c_parent_name) AS parent_name,
                  GROUP_CONCAT(
                    CONCAT(co.co_full_name, ' (', COALESCE(co.co_email,''), ', ', COALESCE(co.co_phone,''), ')')
                    SEPARATOR ' | '
                  ) AS contacts
                FROM companies c
                JOIN typologies s ON s.typo_id = c.fk_typologie_id
                LEFT JOIN parent_companies pc ON pc.parent_id = c.fk_parent_id
                LEFT JOIN contacts co ON co.fk_c_id = c.c_id";
        if ($where) {
            $sql .= ' WHERE ' . \implode(' AND ', $where);
        }
        $sql .= " GROUP BY c.c_id
                  ORDER BY c.c_name ASC
                  LIMIT ? OFFSET ?";
        $params_page = \array_merge($params, [$per_page, $offset]);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params_page);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [$rows, $total_pages, $page];
    }
}
