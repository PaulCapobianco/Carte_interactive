<?php
// src/App/Controllers/Admin/AdminBaseController.php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Security\Auth;

/**
 * Contrôleur de base pour l’espace d’administration.
 *
 * - impose l’authentification “admin” pour tous les contrôleurs qui en héritent ;
 * - applique des en-têtes HTTP adaptés (pas d’indexation, pas de cache).
 *
 * Tous les contrôleurs d’administration doivent étendre cette classe afin de
 * centraliser :
 *  - le contrôle d’accès (Auth::requireAdmin) ;
 *  - la politique de cache HTTP et d’indexation (X-Robots-Tag, Cache-Control…).
 */
abstract class AdminBaseController extends BaseController
{
    /**
     * Initialise le contrôleur d’administration :
     *  - contrôle l’accès (réservé aux administrateurs) ;
     *  - positionne les en-têtes HTTP pour éviter l’indexation et le caching.
     *
     * Le constructeur est exécuté pour chaque requête sur une route admin :
     *  - si l’utilisateur n’est pas admin, Auth::requireAdmin() est responsable
     *    de rediriger ou de lever une exception (selon son implémentation) ;
     *  - les headers HTTP posés ici garantissent que les pages sensibles
     *    (utilisateurs, logs, etc.) ne seront pas mises en cache ni indexées.
     */
    public function __construct()
    {
        // Vérifie que l’utilisateur courant dispose du rôle administrateur.
        // L’appel est bloquant : en cas d’échec, la suite du constructeur
        // n’est normalement jamais exécutée.
        Auth::requireAdmin();

        // Empêche l’indexation par les moteurs de recherche.
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        // Désactive le cache navigateur / proxy pour éviter que des données
        // sensibles restent accessibles dans l’historique.
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    /**
     * Retourne l’identifiant de l’utilisateur connecté.
     *
     * @return int ID de l’utilisateur courant, ou 0 si aucune session valide.
     *
     * Cette méthode encapsule la lecture de $_SESSION['user'] pour :
     *  - centraliser la logique de contrôle de type ;
     *  - éviter de dupliquer le parsing de la session dans chaque contrôleur.
     * Elle suppose qu’Auth::bootstrap() a déjà initialisé la session.
     */
    protected function currentUserId(): int
    {
        if (
            isset($_SESSION['user']) &&
            is_array($_SESSION['user']) &&
            isset($_SESSION['user']['id']) &&
            is_scalar($_SESSION['user']['id'])
        ) {
            // Conversion robuste : tout scalaire (string/int) est casté en int.
            return (int)$_SESSION['user']['id'];
        }

        // 0 est utilisé ici comme “sentinel value” pour signifier l’absence
        // d’utilisateur connecté ou un état de session incohérent.
        return 0;
    }
}
