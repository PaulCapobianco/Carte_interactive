<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\Typologies\DeleteController;
use App\Controllers\Admin\Typologies\ListController;
use App\Controllers\Admin\Typologies\SaveController;
use App\Security\Auth;

final class Typologies extends AdminBaseController
{
    public function index(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePost();
            return;
        }

        (new ListController())->show();
    }

    private function handlePost(): void
    {
        if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
            \http_response_code(400);
            exit('Requête invalide (CSRF).');
        }

        $action = $_POST['action'] ?? '';
        $delete = new DeleteController();

        switch ($action) {
            case 'add':
                (new SaveController())->add((string)($_POST['name'] ?? ''));
                return;
            case 'delete':
                $delete->requestDelete((int)($_POST['id'] ?? 0));
                return;
            case 'reassign_and_delete':
                $delete->reassignAndDelete(
                    (int)($_POST['id'] ?? 0),
                    (int)($_POST['new_typology'] ?? 0)
                );
                return;
            case 'delete_all_companies_and_typology':
                $delete->deleteAll(
                    (int)($_POST['id'] ?? 0),
                    ($_POST['force_delete'] ?? '') === '1'
                );
                return;
            default:
                $this->redirectToList();
        }
    }

    private function redirectToList(): void
    {
        \header('Location: ' . $this->baseUrl() . '/index.php?route=/admin/typologies');
        exit;
    }
}
