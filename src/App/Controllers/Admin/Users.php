<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Admin\Users\CreateController;
use App\Controllers\Admin\Users\DeleteController;
use App\Controllers\Admin\Users\ListController;
use App\Controllers\Admin\Users\RoleController;
use App\Controllers\Admin\Users\UpdateNameController;
use App\Security\Auth;

final class Users extends AdminBaseController
{
    public function index(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->dispatchPost();
            return;
        }

        (new ListController())->show();
    }

    private function dispatchPost(): void
    {
        if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
            \http_response_code(400);
            exit('Requête invalide (CSRF).');
        }

        $action = (string)($_POST['action'] ?? '');

        $controllers = [
            'create_user' => CreateController::class,
            'change_role' => RoleController::class,
            'delete_user' => DeleteController::class,
            'update_name' => UpdateNameController::class,
        ];

        $className = $controllers[$action] ?? CreateController::class;
        $controller = new $className();
        $controller->handle($_POST);
    }
}
