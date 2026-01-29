<?php
declare(strict_types=1);

namespace App\Controllers\Directory;

use App\Controllers\BaseController;
use App\Security\Auth;
use App\Service\GeoService;
use App\Repository\CompanyRepository;
use App\Support\PlainTextSanitizer;
use PDO;

abstract class DirectoryBaseController extends BaseController
{
    use PlainTextSanitizer;

    protected function requireAuth(): void
    {
        Auth::requireLogin();
    }

    protected function repo(PDO $pdo): CompanyRepository
    {
        return new CompanyRepository($pdo);
    }

    protected function filters(): array
    {
        return [
            'typology' => $this->sanitizePlainText((string)($_GET['typology'] ?? ''), 50),
            'dept'     => $this->sanitizePlainText((string)($_GET['dept'] ?? ''), 3),
            'city'     => $this->sanitizePlainText((string)($_GET['city'] ?? ''), 50),
            'parent'   => $this->sanitizePlainText((string)($_GET['parent'] ?? ''), 20),
            'q'        => $this->sanitizePlainText((string)($_GET['q'] ?? ''), 120, true),
        ];
    }

    protected function pagination(): array
    {
        $perPageOpts = [10, 25, 50, 100];
        $perPage     = (int)($_GET['per'] ?? 25);
        if (!\in_array($perPage, $perPageOpts, true)) {
            $perPage = 25;
        }
        $page   = \max(1, (int)($_GET['page'] ?? 1));
        return [$perPage, $page, $perPageOpts];
    }

    protected function geoService(PDO $pdo): GeoService
    {
        return new GeoService($pdo);
    }
}
