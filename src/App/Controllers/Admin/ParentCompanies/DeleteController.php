<?php
declare(strict_types=1);

namespace App\Controllers\Admin\ParentCompanies;

use App\Security\Auth;
use App\Support\Flash;

final class DeleteController extends ParentCompaniesBaseController
{
    public function requestDelete(int $id): void
    {
        $repo = $this->repo();
        if ($id <= 0) {
            Flash::set('error', 'Identifiant de maison mère invalide.');
            $this->redirectToList();
        }

        $parent = $repo->getById($id);
        if (!$parent) {
            Flash::set('error', 'Maison mère introuvable.');
            $this->redirectToList();
        }

        $count = $repo->countCompanies($id);
        if ($count === 0) {
            $this->deleteParent($id, $parent['parent_name'] ?? '');
            return;
        }

        $_SESSION['parent_pending'] = [
            'parent'        => $parent,
            'company_count' => $count,
        ];
        $this->redirectToList();
    }

    public function reassignAndDelete(int $id, ?string $target): void
    {
        $repo = $this->repo();
        if ($id <= 0) {
            Flash::set('error', 'Identifiant de maison mère invalide.');
            $this->redirectToList();
        }
        $parent = $repo->getById($id);
        if (!$parent) {
            Flash::set('error', 'Maison mère introuvable.');
            $this->redirectToList();
        }

        $targetId = null;
        $targetRow = null;
        if ($target !== null && $target !== '' && $target !== 'none') {
            if (!\ctype_digit($target)) {
                Flash::set('error', 'Maison mère de destination invalide.');
                $this->redirectToList();
            }
            $targetId = (int)$target;
            if ($targetId === $id) {
                Flash::set('error', 'Impossible de réaffecter vers la même maison mère.');
                $this->redirectToList();
            }
            $targetRow = $repo->getById($targetId);
            if (!$targetRow) {
                Flash::set('error', 'Maison mère de destination introuvable.');
                $this->redirectToList();
            }
        }

        $pdo = $this->pdo();
        try {
            $pdo->beginTransaction();
            $repo->reassignCompanies($id, $targetId, $targetRow['parent_name'] ?? null);
            $repo->delete($id);
            if (function_exists('log_action')) {
                log_action(
                    $pdo,
                    'parent_company_reassign_delete',
                    Auth::currentUser()['id'] ?? null,
                    0,
                    $parent['parent_name'] ?? '',
                    $targetRow['parent_name'] ?? '—'
                );
            }
            $pdo->commit();
            Flash::set('ok', 'Maison mère supprimée.');
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('error', 'Erreur lors de la réaffectation/suppression.');
        }
        $this->redirectToList();
    }

    private function deleteParent(int $id, string $name): void
    {
        $pdo = $this->pdo();
        $repo = $this->repo();
        try {
            $pdo->beginTransaction();
            $repo->delete($id);
            if (function_exists('log_action')) {
                log_action(
                    $pdo,
                    'parent_company_delete',
                    Auth::currentUser()['id'] ?? null,
                    0,
                    $name,
                    'suppression simple'
                );
            }
            $pdo->commit();
            Flash::set('ok', 'Maison mère supprimée.');
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('error', 'Erreur lors de la suppression.');
        }
        $this->redirectToList();
    }
}
