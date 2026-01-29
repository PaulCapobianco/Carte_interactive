<?php
declare(strict_types=1);

namespace App\Controllers\Admin\ParentCompanies;

use App\Security\Auth;
use App\Support\Flash;

final class ListController extends ParentCompaniesBaseController
{
    public function show(): void
    {
        $repo      = $this->repo();
        $base      = $this->baseUrl();
        $csrfToken = Auth::csrfToken();

        $editingId = isset($_GET['edit']) && \ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;
        $editingParent = null;
        if ($editingId > 0) {
            $editingParent = $repo->getById($editingId);
            if (!$editingParent) {
                Flash::set('error', 'Maison mère introuvable.');
                $this->redirectToList();
            }
            $editingParent['parent_id'] = $editingId;
        }

        $pending = $_SESSION['parent_pending'] ?? null;
        unset($_SESSION['parent_pending']);
        if ($pending) {
            $allParents = $repo->findAllWithStats();
            $pending['others'] = \array_values(\array_filter(
                $allParents,
                static fn(array $row): bool => (int)$row['parent_id'] !== (int)$pending['parent']['parent_id']
            ));
        }

        $perPageOptions = [10, 25, 50, 100];
        $perPage = (int)($_GET['per'] ?? 10);
        if (!\in_array($perPage, $perPageOptions, true)) {
            $perPage = 10;
        }
        $page = \max(1, (int)($_GET['page'] ?? 1));
        $totalCount = $repo->countAll();
        $totalPages = \max(1, (int)\ceil($totalCount / $perPage));
        $page = \min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $parents = $repo->findWithStatsPaginated($perPage, $offset);

        $this->render('Admin/ParentCompanies', [
            'base'            => $base,
            'parents'         => $parents,
            'editingParent'   => $editingParent,
            'pending'         => $pending,
            'error'           => Flash::get('error') ?? '',
            'ok'              => Flash::get('ok') ?? '',
            'csrfToken'       => $csrfToken,
            'perPage'         => $perPage,
            'perPageOptions'  => $perPageOptions,
            'page'            => $page,
            'totalPages'      => $totalPages,
        ]);
    }
}
