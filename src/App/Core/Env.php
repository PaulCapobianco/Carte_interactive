<?php
// src/App/Core/Env.php
declare(strict_types=1);

namespace App\Core;

final class Env
{
    /**
     * Indique si le fichier .env a déjà été chargé dans ce process.
     *
     * Note :
     * - Comme PHP recrée un process (ou un worker FPM) par requête, ce flag
     *   évite simplement les relectures multiples dans un même cycle.
     */
    private static bool $loaded = false;

    /**
     * Charge un fichier .env au plus une fois par process.
     * Ne remplace pas les variables déjà définies dans l'environnement.
     *
     * Stratégie :
     * - construit une liste de chemins possibles pour .env (racine, config, CWD, etc.) ;
     * - prend le premier fichier trouvable (is_file + is_readable) ;
     * - parse ligne par ligne, ignore les commentaires / lignes vides ;
     * - pour chaque "KEY=VALUE", renseigne getenv/$_ENV/$_SERVER si la clé
     *   n’existe pas déjà dans l’environnement.
     *
     * @param string|null $path Chemin explicite vers un .env, prioritaire sur les chemins par défaut.
     */
    public static function load(?string $path = null): void
    {
        // Charge au maximum une seule fois par process (idempotent).
        if (self::$loaded) {
            return;
        }

        $candidates = [];
        if ($path) {
            // Si un chemin explicite est fourni, on le teste en priorité.
            $candidates[] = $path;
        }

        // Chemins possibles pour .env
        // 1) racine projet approx. (src/App/Core -> remonter 2 niveaux)
        $candidates[] = \dirname(__DIR__, 2) . '/.env';         // racine projet
        // 2) cas où le code est imbriqué dans une autre arborescence
        $candidates[] = \dirname(__DIR__, 3) . '/.env';         // projet imbriqué
        // 3) compat : ancien emplacement sous config/
        $candidates[] = \dirname(__DIR__, 2) . '/config/.env';  // compat ancien emplacement

        // 4) répertoire courant d’exécution (utile en CLI ou en dev)
        $cwd = \getcwd();
        if (\is_string($cwd) && $cwd !== '') {
            $candidates[] = $cwd . '/.env';
        }

        $envPath = null;
        foreach ($candidates as $p) {
            // On prend le premier .env existant et lisible
            if (\is_string($p) && \is_file($p) && \is_readable($p)) {
                $envPath = $p;
                break;
            }
        }

        // Aucun .env utilisable trouvé : on ne fait rien, mais on marque comme "chargé"
        // pour ne pas répéter les tentatives.
        if ($envPath === null) {
            self::$loaded = true;
            return;
        }

        // Lecture du fichier .env ligne par ligne (sans lignes vides)
        $lines = @\file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            self::$loaded = true;
            return;
        }

        foreach ($lines as $line) {
            $line = \trim($line);

            // Ignore les commentaires (# ou ;) et les lignes totalement vides
            if ($line === '' || $line[0] === '#' || $line[0] === ';') {
                continue;
            }

            // Format attendu : KEY=VALUE (on ignore les lignes mal formées)
            $pos = \strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key = \trim(\substr($line, 0, $pos));
            $val = \trim(\substr($line, $pos + 1));

            // Retire des guillemets englobants éventuels
            // Exemple : FOO="bar" -> bar ; FOO='bar' -> bar
            if (
                (\str_starts_with($val, '"') && \str_ends_with($val, '"')) ||
                (\str_starts_with($val, "'") && \str_ends_with($val, "'"))
            ) {
                $val = \substr($val, 1, -1);
            }

            // Ne pas écraser une variable d’environnement existante :
            // - priorité à ce qui est déjà défini via le système ou le serveur web.
            if (\getenv($key) === false) {
                \putenv("$key=$val");
                // On synchronise également $_ENV et $_SERVER pour les codes
                // qui s’appuient sur ces superglobaux plutôt que sur getenv().
                $_ENV[$key]    = $val;
                $_SERVER[$key] = $val;
            }
        }

        self::$loaded = true;
    }

    /**
     * Retourne la valeur d'une variable d'environnement ou une valeur par défaut.
     *
     * Cette méthode centralise l’accès aux variables d’environnement, ce qui permet
     * éventuellement, plus tard, d’ajouter :
     * - une couche de cache,
     * - une normalisation,
     * - ou un fallback sur un autre système de configuration.
     *
     * @param string $key     Nom de la variable
     * @param mixed  $default Valeur renvoyée si la variable n’est pas définie
     * @return mixed          Chaîne issue de getenv() ou valeur par défaut
     */
    public static function get(string $key, $default = null)
    {
        // getenv() retourne false si la variable n’est pas définie.
        $v = \getenv($key);
        return ($v === false || $v === null) ? $default : $v;
    }
}
