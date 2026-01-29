<?php
// src/App/Core/Router.php
declare(strict_types=1);

namespace App\Core;

/**
 * Routeur très simple basé sur le chemin et la méthode HTTP.
 * - Enregistre des routes GET/POST ou multi-méthodes
 * - Résout vers un callable ou un couple [Controller::class, 'method']
 *
 * Notes de conception :
 * - Pas de notion de paramètres dynamiques dans l’URL (pas de /user/{id}, etc.) :
 *   toute la dynamique passe par la query-string (ex. ?route=/company&id=123).
 * - Pensé pour rester minimaliste et lisible : pas de dépendance à un framework.
 * - Suffisant dans le contexte de l’appli où le front-controller (index.php)
 *   transmet un chemin logique via ?route=...
 */
final class Router
{
    /**
     * Liste des routes déclarées.
     *
     * Chaque entrée contient :
     *  - methods : liste des méthodes HTTP autorisées (GET, POST, …)
     *  - path    : chemin normalisé ("/foo/bar")
     *  *          (on s’assure toujours qu’il commence par un seul "/")
     *  - handler : callable ou [NomDeClasse::class, "méthode"]
     *
     * @var array<int,array{methods: string[], path: string, handler: callable|array}>
     */
    private array $routes = [];

    /**
     * Déclare une route accessible en GET.
     *
     * @param string         $path    Chemin de la route (ex: "/login" ou "login")
     * @param callable|array $handler Callable ou [Controller::class, 'method']
     */
    public function get(string $path, callable|array $handler): void
    {
        $this->map(['GET'], $path, $handler);
    }

    /**
     * Déclare une route accessible en POST.
     *
     * @param string         $path    Chemin de la route (ex: "/login" ou "login")
     * @param callable|array $handler Callable ou [Controller::class, 'method']
     */
    public function post(string $path, callable|array $handler): void
    {
        $this->map(['POST'], $path, $handler);
    }

    /**
     * Déclare une route pour plusieurs méthodes HTTP.
     *
     * Exemple :
     *   $router->match(['GET','POST'], '/login', [AuthController::class, 'login']);
     *
     * @param string[]       $methods Méthodes HTTP autorisées (GET, POST, ...)
     * @param string         $path    Chemin de la route
     * @param callable|array $handler Callable ou [Controller::class, 'method']
     */
    public function match(array $methods, string $path, callable|array $handler): void
    {
        $this->map($methods, $path, $handler);
    }

    /**
     * Enregistre la route dans le tableau interne.
     *
     * Responsabilités :
     * - normaliser le chemin (préfixe "/" unique, pas de trailing slash superflu),
     * - normaliser les méthodes HTTP en majuscules,
     * - stocker le handler tel quel (callable ou [Classe, méthode]).
     *
     * @param string[]       $methods
     * @param string         $path
     * @param callable|array $handler
     */
    private function map(array $methods, string $path, callable|array $handler): void
    {
        // Normalise le chemin pour éviter les doublons de style "/foo", "foo/", etc.
        $path    = '/' . \trim($path, '/');
        // Normalise les méthodes HTTP en majuscules pour les comparaisons.
        $methods = \array_map('strtoupper', $methods);

        $this->routes[] = [
            'methods' => $methods,
            'path'    => $path,
            'handler' => $handler,
        ];
    }

    /**
     * Recherche une route correspondant au chemin et à la méthode actuel,
     * puis exécute le handler associé.
     *
     * - Si le handler est de la forme [Controller::class, 'method'], le contrôleur
     *   est instancié puis la méthode appelée.
     * - Si le handler est un callable direct, il est exécuté tel quel.
     * - Si aucune route ne correspond, une 404 est renvoyée.
     *
     * Fonctionnement typique :
     *   - index.php récupère ?route=/quelque-chose
     *   - dispatch('/quelque-chose') est appelé
     *   - on boucle sur les routes pour trouver un match exact sur path+method.
     *
     * @param string $path Chemin demandé (souvent valeur de "route" dans la query)
     */
    public function dispatch(string $path): void
    {
        // Méthode HTTP normalisée (GET, POST, …) — par défaut GET si non disponible.
        $method = \strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        // Normalisation du chemin pour être cohérent avec map().
        $path   = '/' . \trim($path, '/');

        foreach ($this->routes as $route) {
            // Match strict sur le chemin + méthode autorisée
            if ($route['path'] === $path && \in_array($method, $route['methods'], true)) {
                $handler = $route['handler'];

                // Handler de type [Controller::class, 'method']
                if (\is_array($handler) && isset($handler[0]) && \is_string($handler[0]) && \class_exists($handler[0])) {
                    $class      = $handler[0];
                    // Permet d’utiliser [Controller::class] avec __invoke si aucun index 1 n’est fourni.
                    $methodName = $handler[1] ?? '__invoke';

                    // Instanciation du contrôleur ciblé.
                    $controller = new $class();

                    // Sécurise l’appel : on vérifie que la méthode existe bien.
                    if (!\method_exists($controller, $methodName)) {
                        \http_response_code(500);
                        echo 'Méthode contrôleur introuvable.';
                        return;
                    }

                    // Délègue le traitement de la requête à la méthode du contrôleur.
                    $controller->$methodName();
                    return;
                }

                // Callable direct (closure, fonction globale, etc.)
                if (\is_callable($handler)) {
                    $handler();
                    return;
                }

                // Cas d’erreur de configuration : aucun des deux formats n’est valide.
                \http_response_code(500);
                echo 'Handler de route invalide.';
                return;
            }
        }

        // Aucune route trouvée : 404 HTTP minimaliste.
        \http_response_code(404);
        echo 'Page non trouvée.';
    }
}
