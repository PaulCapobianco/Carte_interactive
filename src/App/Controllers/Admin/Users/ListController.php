<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Users;

use App\Security\Auth;
use App\Support\Flash;
use PDO;

final class ListController extends UsersBaseController
{
    public function show(): void
    {
        $pdo = $this->pdo();
        $rolesData = $this->loadRoles($pdo);
        $stmt = $pdo->query("
            SELECT
              u.u_id,
              u.u_name,
              u.u_email,
              r.r_name AS role,
              u.email_verified_at
            FROM users u
            JOIN roles r ON u.fk_r_id = r.r_id
            ORDER BY u.u_id DESC
        ");
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $csrfToken = Auth::csrfToken();

        $this->render('Admin/Users', [
            'base'      => $this->baseUrl(),
            'users'     => $users,
            'roles'     => $rolesData['list'],
            'error'     => Flash::get('error') ?? '',
            'csrfToken' => $csrfToken,
        ]);
    }
}
