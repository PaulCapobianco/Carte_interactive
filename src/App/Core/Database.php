<?php
// src/App/Core/Database.php
declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    /**
     * Instance PDO partagée pour tout le process PHP.
     *
     * Remarque :
     * - On reste volontairement sur un singleton simple : dans un contexte PHP "classique"
     *   (Apache/mod_php, FPM, CLI), chaque requête a son propre process et donc sa propre
     *   connexion, mais on évite de recréer plusieurs fois la connexion au sein d’un même
     *   cycle de requête.
     */
    private static ?PDO $pdo = null;

    /**
     * Retourne une connexion PDO partagée (singleton).
     *
     * Configuration MySQL appliquée :
     * - encodage utf8mb4 / collation utf8mb4_unicode_ci
     * - mode SQL strict
     * - multi-statements désactivés
     *
     * Les paramètres sont lus depuis les variables d’environnement (.env).
     *
     * Points d’attention :
     * - En cas d’échec de connexion, on journalise tous les DSN testés en erreur,
     *   sans jamais exposer le mot de passe en clair.
     * - En environnement de développement (APP_ENV=dev/local/development), on affiche
     *   les détails pour faciliter le debug de configuration.
     * - En production, on renvoie une erreur générique 500 sans fuite d’information
     *   sensible.
     */
    public static function getConnection(): PDO
    {
        // Si l’instance PDO existe déjà, on la réutilise (singleton).
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        // Chargement du fichier .env et des variables d’environnement associées.
        Env::load();

        // Normalisation de l’environnement applicatif (prod, dev, local, etc.)
        $appEnv = \strtolower((string) Env::get('APP_ENV', 'production'));
        $isDev  = \in_array($appEnv, ['dev', 'local', 'development'], true);

        // Paramètres de connexion issus de la configuration
        // (note : valeurs par défaut raisonnables pour un environnement local).
        $user   = (string) Env::get('DB_USER', 'admin');
        $pass   = (string) Env::get('DB_PASS', '');
        $name   = (string) Env::get('DB_NAME', 'carte_entreprise');
        $host   = (string) Env::get('DB_HOST', '127.0.0.1');
        $port   = (string) Env::get('DB_PORT', '3306');
        $dsnEnv = (string) Env::get('DB_DSN', '');
        $socket = (string) Env::get('DB_SOCKET', '');

        // Liste des DSN à tester, dans l’ordre de préférence
        // 1) DSN fourni explicitement (permet de bypasser toute logique standard),
        // 2) connexion par socket Unix si déclarée,
        // 3) connexion TCP classique (host/port),
        // 4) fallback explicite sur 127.0.0.1 si host=localhost (évite certains soucis de résolution).
        $dsns = [];
        if ($dsnEnv !== '') {
            $dsns[] = $dsnEnv;
        } else {
            if ($socket !== '') {
                $dsns[] = "mysql:unix_socket={$socket};dbname={$name};charset=utf8mb4";
            }
            $dsns[] = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
            if ($host === 'localhost') {
                $dsns[] = "mysql:host=127.0.0.1;port={$port};dbname={$name};charset=utf8mb4";
            }
        }

        // Options PDO standardisées pour toute l’application :
        // - Exceptions sur les erreurs SQL,
        // - FETCH_ASSOC par défaut,
        // - emulate prepares désactivé pour profiter des vrais prepared statements,
        // - charset/colllation utf8mb4 configurés en session,
        // - multi-statements désactivés pour limiter l’impact de certaines injections.
        $options = [
            PDO::ATTR_ERRMODE                => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE     => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES       => false,
            PDO::MYSQL_ATTR_INIT_COMMAND     => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ];

        // On accumule les messages d’erreur pour les journaliser à la fin
        // (et éventuellement les afficher en DEV).
        $errors = [];

        foreach ($dsns as $tryDsn) {
            try {
                // Tentative de connexion avec le DSN courant
                self::$pdo = new PDO($tryDsn, $user, $pass, $options);

                // Tente d’appliquer un sql_mode strict au niveau session
                // (certains hébergeurs n’autorisent pas cette modification).
                try {
                    self::$pdo->exec(
                        "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'"
                    );
                } catch (\Throwable $e) {
                    // Ignoré : certains serveurs n’acceptent pas ce sql_mode
                    // (on ne casse pas l’application pour autant).
                }

                // Compatibilité avec l’ancien code procédural (variable globale)
                // À terme, on pourrait retirer cette ligne si tout le code legacy
                // est migré vers Database::getConnection().
                $GLOBALS['pdo'] = self::$pdo;

                return self::$pdo;
            } catch (\Throwable $e) {
                // On n’interrompt pas encore : on note l’erreur et on tente
                // le DSN suivant. Le message d’erreur est volontairement
                // compact mais suffisant pour le debug côté serveur.
                $errors[] =
                    '[' . \date('c') . '] ' .
                    'Fail DSN="' . $tryDsn . '" ' .
                    'code=' . ($e->getCode() ?: 'n/a') . ' ' .
                    'msg=' . $e->getMessage();
            }
        }

        // Journalisation des erreurs de connexion côté serveur
        // (toutes les tentatives sont loguées, sans exposer les credentials).
        foreach ($errors as $line) {
            @\error_log('[db] ' . $line);
        }

        // En environnement de développement, on affiche les détails des tentatives
        // pour aider à diagnostiquer rapidement un problème de configuration.
        if ($isDev) {
            \header('Content-Type: text/plain; charset=utf-8');
            echo "Erreur de connexion base de données (mode DEV)\n\n";
            echo "Tentatives DSN:\n" . \implode("\n", $errors) . "\n\n";
            echo "ENV (sans mot de passe en clair):\n";
            echo "  DB_HOST={$host}\n";
            echo "  DB_PORT={$port}\n";
            echo "  DB_NAME={$name}\n";
            echo "  DB_USER={$user}\n";
            echo "  DB_PASS=" . (\strlen($pass) ? '********' : '(vide)') . "\n";
            echo "  DB_SOCKET=" . ($socket ?: '(vide)') . "\n";
            echo "  DB_DSN=" . ($dsnEnv ?: '(vide)') . "\n";
            exit;
        }

        // En production, on se contente d’un message générique,
        // avec un code 500, sans exposer la configuration interne.
        \http_response_code(500);
        exit('Erreur de connexion base de données.');
    }
}
