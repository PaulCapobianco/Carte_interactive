<?php
// src/App/Controllers/BaseController.php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use PDO;

/**
 * Contrôleur de base pour l’ensemble des contrôleurs HTTP.
 *
 * Fournit :
 * - un mécanisme de rendu de vues,
 * - un calcul de base URL cohérent,
 * - un accès centralisé à la connexion PDO.
 *
 * Ce contrôleur ne contient volontairement aucune logique métier :
 * il sert de “socle” technique commun pour les contrôleurs applicatifs
 * (AuthController, Home, Admin\*, etc.).
 */
abstract class BaseController
{
    /**
     * Rend une vue située dans src/Views.
     *
     * Convention :
     * - $view correspond à un chemin logique relatif à src/Views (sans extension),
     *   ex. "Home" → src/Views/Home.php, "Admin/Users" → src/Views/Admin/Users.php.
     * - $data est un tableau associatif de variables passées à la vue :
     *   la clé devient le nom de variable dans la portée de la vue.
     *
     * Attention :
     * - si la vue n’existe pas, on renvoie un HTTP 500 avec un message générique.
     * - on utilise EXTR_SKIP pour ne pas écraser d’éventuelles variables déjà définies.
     *
     * @param string $view  Nom logique de la vue (ex. "Home" ou "Admin/Users").
     * @param array  $data  Données passées à la vue : la clé devient le nom de variable.
     */
    protected function render(string $view, array $data = []): void
    {
        // On remonte jusqu’à la racine du projet (src/App/Controllers → +3 niveaux)
        $projectRoot = \dirname(__DIR__, 3);
        $viewPath    = $projectRoot . '/src/Views/' . $view . '.php';

        // Sécurise le rendu : si la vue n’existe pas, on évite un require fatal
        if (!\is_file($viewPath)) {
            \http_response_code(500);
            echo 'Vue introuvable';
            return;
        }

        // Expose chaque entrée de $data comme variable locale dans la vue.
        // Exemple : ['base' => '/public'] → $base disponible dans la vue.
        \extract($data, \EXTR_SKIP);

        // Inclusion simple de la vue (pas de moteur de template externe)
        require $viewPath;
    }

    /**
     * Retourne la base URL calculée à partir de SCRIPT_NAME.
     *
     * Utilisé principalement pour construire des liens absolus dans les vues
     * (CSS, JS, routes internes) sans dépendre d’un chemin codé en dur.
     *
     * Exemple :
     * - si SCRIPT_NAME = "/site_carte_interactive_refacto/public/index.php"
     *   → baseUrl() = "/site_carte_interactive_refacto/public"
     * - si l'appli est à la racine du vhost
     *   → baseUrl() = ""
     *
     * @return string Chemin de base (préfixe) à utiliser pour les URLs internes.
     */
    protected function baseUrl(): string
    {
        return \rtrim(\dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    }

    /**
     * Retourne la connexion PDO partagée de l’application.
     *
     * La configuration (DSN, options, encodage, etc.) est centralisée dans
     * App\Core\Database::getConnection(), ce qui évite de dupliquer la logique
     * de connexion dans chaque contrôleur.
     *
     * @return PDO Connexion configurée via App\Core\Database.
     */
    protected function pdo(): PDO
    {
        return Database::getConnection();
    }
}
