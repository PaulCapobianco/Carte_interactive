<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\ParentCompanies\DeleteController;
use App\Controllers\Admin\ParentCompanies\ListController;
use App\Controllers\Admin\ParentCompanies\SaveController;
use App\Security\Auth;

final class ParentCompanies extends AdminBaseController
{
    public function index(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePost();
            return;
        }

        (new ListController())->show();
    }

    public function show(): void
    {
        $repo = new \App\Repository\ParentCompanyRepository($this->pdo());
        $base = $this->baseUrl();
        $id = isset($_GET['id']) && \ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            \http_response_code(404);
            echo 'Maison mère introuvable.';
            return;
        }

        $parent = $repo->getById($id);
        if (!$parent) {
            \http_response_code(404);
            echo 'Maison mère introuvable.';
            return;
        }

        $companies = $repo->getCompaniesForParent($id);

        $this->render('Admin/ParentCompanyShow', [
            'base'      => $base,
            'parent'    => $parent,
            'companies' => $companies,
        ]);
    }

    private function handlePost(): void
    {
        if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
            \http_response_code(400);
            exit('Requête invalide (CSRF).');
        }

        $action = $_POST['action'] ?? '';
        switch ($action) {
            case 'save_parent':
                (new SaveController())->handle($_POST);
                return;
            case 'request_delete':
                (new DeleteController())->requestDelete((int)($_POST['parent_id'] ?? 0));
                return;
            case 'reassign_delete':
                (new DeleteController())->reassignAndDelete(
                    (int)($_POST['parent_id'] ?? 0),
                    $_POST['new_parent_id'] ?? null
                );
                return;
            default:
                $this->redirectToList();
        }
    }

    private function redirectToList(): void
    {
        \header('Location: ' . $this->baseUrl() . '/index.php?route=/admin/parent-companies');
        exit;
    }
}
