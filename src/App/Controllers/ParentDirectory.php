<?php
// src/App/Controllers/ParentDirectory.php
// Liste simple des maisons mères avec lien vers la fiche publique.

declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Security\Auth;

final class ParentDirectory extends BaseController
{
    public function index(): void
    {
        Auth::requireLogin();

        $pdo  = $this->pdo();
        $base = $this->baseUrl();

        $perOpts = [10, 25, 50, 100];
        $per     = (int)($_GET['per'] ?? 25);
        if (!in_array($per, $perOpts, true)) {
            $per = 25;
        }
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $offset = ($page - 1) * $per;

        $total = (int)$pdo->query('SELECT COUNT(*) FROM parent_companies')->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $per));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $per;

        $stmt = $pdo->prepare("SELECT parent_id, parent_name, city, postal_code FROM parent_companies ORDER BY parent_name LIMIT :lim OFFSET :off");
        $stmt->bindValue(':lim', $per, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->render('ParentDirectory', [
            'base'       => $base,
            'parents'    => $parents,
            'per'        => $per,
            'perOpts'    => $perOpts,
            'page'       => $page,
            'total'      => $total,
            'totalPages' => $totalPages,
        ]);
    }
}
