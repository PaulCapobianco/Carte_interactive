<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Typologies;

use App\Security\Auth;
use App\Support\Flash;

final class ListController extends TypologiesBaseController
{
    public function show(): void
    {
        $pdo = $this->pdo();
        $typologies = $pdo->query("SELECT typo_id, typo_name FROM typologies ORDER BY typo_name ASC")
                          ->fetchAll(\PDO::FETCH_ASSOC);

        $this->render('Admin/Typologies', [
            'base'      => $this->baseUrl(),
            'typologies'=> $typologies,
            'error'     => Flash::get('error') ?? '',
            'ok'        => Flash::get('ok') ?? '',
            'pending'   => $_SESSION['typology_pending'] ?? null,
            'csrfToken' => Auth::csrfToken(),
        ]);
        unset($_SESSION['typology_pending']);
    }
}
