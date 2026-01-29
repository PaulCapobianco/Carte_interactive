<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\Companies\BulkController;
use App\Controllers\Admin\Companies\ListController;
use App\Controllers\Admin\Companies\ManageController;
use App\Security\Auth;

final class Companies extends AdminBaseController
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
            exit('CSRF');
        }

        $action = (string)($_POST['action'] ?? 'create');

        if (\in_array($action, ['bulk_reassign', 'bulk_delete', 'reassign_typology_quick'], true)) {
            (new BulkController())->handle($action);
            return;
        }

        $manage = new ManageController();
        switch ($action) {
            case 'update_company':
                $manage->update();
                return;
            case 'delete_company':
                $manage->delete();
                return;
            case 'create':
            default:
                $manage->create();
                return;
        }
    }
}
