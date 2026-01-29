<?php
// site_carte_interactive_refacto/src/App/Controllers/Home.php
declare(strict_types=1);

namespace App\Controllers;

use App\Security\Auth;
use App\Repository\CompanyRepository;
use App\Service\GeoService;
use App\Service\HomeService;

/**
 * Contrôleur de la page d’accueil (vue carte + dernières entreprises).
 *
 * Responsabilités :
 * - AuthN (accès réservé aux utilisateurs connectés).
 * - Orchestration des services (repository/geo/home).
 * - Préparation d’un view-model pour la vue HTML.
 * - Prend en charge un mode JSON (ajax=1 ou Accept: application/json)
 *   pour permettre un rafraîchissement asynchrone (fetch) côté client
 *   sans rechargement complet de la page.
 */
class Home extends BaseController
{
    public function index(): void
    {
        // 1) Accès réservé
        Auth::requireLogin();

        // 2) Contexte
        $pdo  = $this->pdo();
        $base = $this->baseUrl();

        // 3) Filtres GET (partagés HTML/JSON)
        $filter_typology = isset($_GET['typology']) ? \trim((string) $_GET['typology']) : '';
        $filter_dept   = isset($_GET['dept'])   ? \trim((string) $_GET['dept'])   : '';
        $filter_city   = isset($_GET['city'])   ? \trim((string) $_GET['city'])   : '';
        $filter_parent = isset($_GET['parent']) ? \trim((string) $_GET['parent']) : '';
        $search_q      = isset($_GET['q'])      ? \trim((string) $_GET['q'])      : '';
        $focusId       = isset($_GET['c_id'])   ? (int) $_GET['c_id']             : 0;

        // 4) Dernières entreprises : limite figée à 5, sans pagination
        $recentLimit = 5;   // <- figé
        $recentPage  = 1;   // <- figé (pas de pagination)

        // 5) Services métier
        $companyRepo = new CompanyRepository($pdo);
        $homeService = new HomeService($companyRepo);
        $geoService  = new GeoService($pdo);

        // 6) Listes de filtres (dept/cities)
        $deptOptions = $geoService->listDepartments();
        $cities      = $geoService->listCities(
            $filter_dept !== '' ? $filter_dept : null,
            \ctype_digit($filter_typology) ? (int) $filter_typology : null,
            $search_q !== '' ? $search_q : null
        );

        // 7) View-model global (pour HTML ou JSON)
        $homeData = $homeService->buildHomeData(
            $filter_typology !== '' ? $filter_typology : null,
            $filter_dept   !== '' ? $filter_dept   : null,
            $filter_city   !== '' ? $filter_city   : null,
            $filter_parent !== '' ? $filter_parent : null,
            $search_q,
            $recentLimit,
            $recentPage
        );

        // 8) Mode JSON (AJAX) — visible pour le jury côté front (fetch → render)
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        $isAjax = (($_GET['ajax'] ?? '') === '1') || \str_contains($accept, 'application/json');

        if ($isAjax) {
            \header('Content-Type: application/json; charset=utf-8');
            echo \json_encode(
                [
                    'companies' => $homeData['companies'],
                    'focusId'   => $focusId,
                    'recent'    => $homeData['recent'],
                    'recentLimit' => $recentLimit, // fixe à 5, mais info utile côté front
                ],
                \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES
            );
            return;
        }

        // 9) Rendu HTML classique
        $parentCompanies = $companyRepo->getAllParentCompanies();

        $this->render('Home', [
            'base'          => $base,
            'deptOptions'   => $deptOptions,
            'cities'        => $cities,
            'filter_typology' => $filter_typology,
            'filter_dept'   => $filter_dept,
            'filter_city'   => $filter_city,
            'filter_parent' => $filter_parent,
            'search_q'      => $search_q,
            'focusId'       => $focusId,
            'parentCompanies' => $parentCompanies,
            'typologies'       => $homeData['typologies'],
            'companies'     => $homeData['companies'],
            'totalAll'      => $homeData['totalAll'],
            'totalGeocoded' => $homeData['totalGeocoded'],
            'recent'        => $homeData['recent'], // contiendra juste 5 éléments
        ]);
    }
}
