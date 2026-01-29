<?php
// site_carte_interactive_refacto/public/index.php
declare(strict_types=1);

/**
 * Front controller HTTP de l'application.
 * Charge l'autoload, la configuration globale et initialise le routeur.
 *
 * C’est le seul point d’entrée public :
 * - tous les accès passent par ce fichier (architecture type "front controller"),
 * - il se charge de préparer l’environnement (sécurité, DB, helpers),
 * - puis délègue le traitement à un contrôleur via le Router.
 */

use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\Company;
use App\Controllers\Directory;
use App\Controllers\Home;
use App\Controllers\Forgot;
use App\Controllers\LegalNotice;
use App\Controllers\PrivacyPolicy;
use App\Controllers\Profile;
use App\Controllers\EmailChange;
use App\Controllers\Reset;
use App\Controllers\Verify;
use App\Controllers\Register;
use App\Controllers\Admin\Companies as AdminCompanies;
use App\Controllers\Admin\ExportCompanies as AdminExportCompanies;
use App\Controllers\Admin\Typologies as AdminTypologies;
use App\Controllers\Admin\ParentCompanies as AdminParentCompanies;
use App\Controllers\Admin\Users as AdminUsers;
use App\Controllers\Admin\ActivityRole as AdminActivityRole;
use App\Controllers\Admin\SessionLogs as AdminSessionLogs;
use App\Controllers\Admin\DataTransfers as AdminDataTransfers;
use App\Controllers\Admin\Messages as AdminMessages;
use App\Controllers\Messages;
use App\Security\Auth;

// Chargement de l’autoload Composer (classes du projet + dépendances).
require_once __DIR__ . '/../vendor/autoload.php';
// Initialisation des en-têtes de sécurité HTTP (CSP, HSTS, IP client, etc.).
require_once __DIR__ . '/../config/security_headers.php';
// Mise en place de la connexion PDO + helpers env()/db().
require_once __DIR__ . '/../config/db.php';
// Helpers applicatifs globaux (flash messages, env, géocodage, etc.).
require_once __DIR__ . '/../config/app_helpers.php';
// Helpers liés à la géographie (départements / villes).
require_once __DIR__ . '/../config/geo.php';

// Bootstrap de la couche d’authentification :
// - gestion de la session utilisateur,
// - récupération de l’état connecté / non connecté,
// - préparation éventuelle de contextes globaux (middleware, etc.).
Auth::bootstrap();

// Récupération de la route demandée via ?route=
// Exemple : index.php?route=/directory
$route = $_GET['route'] ?? '/';
// Normalisation : on impose toujours un slash au début ("/home", "/admin/…").
$route = '/' . ltrim($route, '/');

// Instanciation du routeur maison.
// Le Router se charge de faire correspondre (méthode HTTP, URL) -> (contrôleur, méthode).
$router = new Router();

// --- Routes Auth / Connexion ---

$router->match(['GET', 'POST'], '/login',    [AuthController::class, 'login']);
$router->get(                '/logout',      [AuthController::class, 'logout']);

// --- Routes inscription / gestion de compte ---

$router->match(['GET', 'POST'], '/register', [Register::class, 'index']);

$router->match(['GET', 'POST'], '/forgot',   [Forgot::class, 'index']);

$router->get('/verify', [Verify::class, 'index']);
$router->match(['GET', 'POST'], '/set-password', [\App\Controllers\FirstPassword::class, 'index']);

$router->match(['GET', 'POST'], '/profile', [Profile::class, 'index']);

$router->match(['POST'], '/resend-email-change', [EmailChange::class, 'resend']);

$router->match(['GET', 'POST'], '/reset', [Reset::class, 'index']);

// --- Pages statiques / légales ---

$router->get('/legal-notice',   [LegalNotice::class,   'index']);
$router->get('/privacy-policy', [PrivacyPolicy::class, 'index']);
$router->match(['GET','POST'], '/messages', [Messages::class, 'index']);

// --- Pages publiques métier ---

$router->get('/',     [Home::class, 'index']);
$router->get('/home', [Home::class, 'index']);

$router->get('/company',        [Company::class, 'show']);
// Compatibilité avec une ancienne URL historique : /company_viewer
$router->get('/company_viewer', [Company::class, 'show']); // compat ancienne URL

$router->get('/parent-company', [\App\Controllers\ParentCompany::class, 'show']);
$router->get('/parent-directory', [\App\Controllers\ParentDirectory::class, 'index']);

$router->get('/directory', [Directory::class, 'index']);

// --- Espace d’administration ---

$router->match(['GET', 'POST'], '/admin/companies', [AdminCompanies::class, 'index']);

$router->get('/admin/export-companies', [AdminExportCompanies::class, 'index']);

$router->match(['GET', 'POST'], '/admin/typologies', [AdminTypologies::class, 'index']);
$router->match(['GET', 'POST'], '/admin/parent-companies', [AdminParentCompanies::class, 'index']);
$router->get('/admin/parent-company', [AdminParentCompanies::class, 'show']);

$router->match(['GET', 'POST'], '/admin/users', [AdminUsers::class, 'index']);

$router->get('/admin/activity-role', [AdminActivityRole::class, 'index']);

$router->get('/admin/session-logs', [AdminSessionLogs::class, 'index']);
$router->get('/admin/data-transfers', [AdminDataTransfers::class, 'index']);
$router->match(['GET','POST'], '/admin/messages', [AdminMessages::class, 'index']);

// Déclenche la résolution de la route et l’exécution du contrôleur associé.
// Si aucune route ne matche, le Router est responsable de renvoyer une 404 appropriée.
$router->dispatch($route);
