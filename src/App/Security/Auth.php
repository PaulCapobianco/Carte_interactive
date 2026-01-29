<?php
// site_carte_interactive_refacto/src/App/Security/Auth.php
declare(strict_types=1);

namespace App\Security;

use PDO;
use App\Core\Database;
use App\Security\Traits\AuthSessionTrait;

/**
 * Service centralisé d'authentification et de gestion de session.
 *
 * Responsabilités principales :
 * - démarrage sécurisé de la session PHP ;
 * - gestion du timeout d’inactivité ;
 * - rotation régulière du session_id ;
 * - helpers d’accès à l’utilisateur courant et aux rôles ;
 * - journalisation des événements d’authentification.
 *
 * Ce service est statique pour être facilement accessible depuis
 * n’importe quel contrôleur sans instanciation explicite.
 */
final class Auth
{
    use AuthSessionTrait;

    /** Durée maximale d’inactivité avant expiration de la session (en secondes). */
    private const INACTIVITY_TIMEOUT = 600; // 10 min

    /** Intervalle minimal entre deux regenerations de session_id (en secondes). */
    private const SESSION_REGEN_INTERVAL = 30;

    /** Nom du cookie de session utilisé par l’application. */
    private const SESSION_NAME = 'mroad_sess';

    /** Fuseau horaire utilisé pour les horodatages d’auth/logs. */
    private const TIMEZONE = 'Europe/Paris';

    /**
     * Point d’entrée d’initialisation de l’authentification.
     *
     * À appeler très tôt (ex. dans public/index.php) :
     * - configure le fuseau horaire ;
     * - démarre une session sécurisée ;
     * - applique le timeout d’inactivité ;
     * - gère la rotation périodique du session_id.
     *
     * L’ordre d’appel est important : la session doit être démarrée
     * avant de pouvoir gérer l’inactivité et la rotation.
     */
    public static function bootstrap(): void
    {
        \date_default_timezone_set(self::TIMEZONE);

        self::startSecureSession();
        self::handleInactivityTimeout();
        self::maybeRegenerateSessionId();
    }

    /* ===========================================================
       0) Session sécurisée
       =========================================================== */

    /**
     * Détermine si la requête est servie en HTTPS (directement ou via proxy).
     *
     * On prend en compte :
     * - la variable HTTPS (classique),
     * - le port 443,
     * - l’en-tête HTTP_X_FORWARDED_PROTO (cas reverse proxy).
     */
    /* ===========================================================
       1) IP, label utilisateur & logs (error_log + BDD)
       =========================================================== */

    /**
     * Résout l’adresse IP client, en passant par un helper éventuel.
     *
     * Si la fonction globale client_ip() existe, on lui délègue la logique
     * (prise en compte des proxies), sinon on se rabat sur REMOTE_ADDR.
     */
    private static function clientIp(): string
    {
        if (\function_exists('client_ip')) {
            return (string) \client_ip();
        }
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /**
     * Construit une étiquette lisible pour un utilisateur à partir d’un tableau de données.
     *
     * L’objectif est d’avoir un libellé cohérent et compréhensible dans les logs,
     * même si les clés disponibles varient selon le contexte.
     */
    private static function userLabelFromArray(array $user): string
    {
        $get = static function (string $k) use ($user) {
            return isset($user[$k]) && \trim((string) $user[$k]) !== '' ? \trim((string) $user[$k]) : null;
        };

        // Priorité au champ "u_name" (nom complet en base)
        if ($v = $get('u_name')) {
            return $v;
        }
        // Sinon, on tente quelques alias courants
        foreach (['display_name', 'full_name', 'name', 'username'] as $k) {
            if ($v = $get($k)) {
                return $v;
            }
        }

        // Reconstruction éventuelle à partir de first_name/last_name
        $fn   = $get('first_name') ?? $get('prenom');
        $ln   = $get('last_name')  ?? $get('nom');
        $full = \trim(($fn ?? '') . ' ' . ($ln ?? ''));
        if ($full !== '') {
            return $full;
        }

        // À défaut, on dérive un libellé depuis l’email
        if ($email = $get('email') ?? $get('u_email')) {
            $local = \strtolower(\strtok($email, '@') ?: $email);
            $local = (string) \preg_replace('~[._\-]+~', ' ', $local);
            return \mb_convert_case(\trim($local), \MB_CASE_TITLE, 'UTF-8');
        }

        // Dernier recours : libellé générique
        return 'Utilisateur inconnu';
    }

    /**
     * Point d’écriture unique pour les logs de session techniques.
     *
     * Permet de préfixer de manière homogène les lignes d’error_log().
     */
    private static function sessionLogWrite(string $line): void
    {
        \error_log('[session] ' . \trim($line));
    }

    /**
     * Journalise un événement de session au format lisible dans error_log().
     *
     * Exemple : "[2024-01-01 12:34:56] Connexion réussie de John Doe depuis 1.2.3.4"
     */
    private static function sessionLogEvent(string $type, ?string $label = null, ?string $ip = null): void
    {
        $time  = \date('Y-m-d H:i:s');
        $ip    = $ip    ?? self::clientIp();
        $label = $label ?? 'Utilisateur inconnu';
        self::sessionLogWrite("[$time] $type de $label depuis $ip");
    }

    /* ===========================================================
       2) Journal auth_activity en BDD
       =========================================================== */

    /**
     * Ajoute un enregistrement dans la table auth_activity.
     *
     * Doit rester non bloquant : en cas d’erreur, l’authentification continue.
     * On loggue notamment :
     * - type d’événement (login_success, login_failure, logout, session_expired, etc.)
     * - utilisateur (id + label lisible),
     * - email,
     * - IP / User-Agent,
     * - horodatage.
     */
    public static function logAuthActivity(
        string $eventType,
        ?int $userId,
        ?string $label,
        ?string $email,
        ?string $ip,
        ?string $ua
    ): void {
        try {
            $pdo = Database::getConnection();
            if (!$pdo instanceof PDO) {
                return;
            }

            $stmt = $pdo->prepare("
                INSERT INTO auth_activity (
                    event_type,
                    user_id,
                    label,
                    email,
                    ip_address,
                    user_agent,
                    created_at
                ) VALUES (
                    :event_type,
                    :user_id,
                    :label,
                    :email,
                    :ip,
                    :ua,
                    NOW()
                )
            ");
            $stmt->execute([
                ':event_type' => $eventType,
                ':user_id'    => $userId ?: null,
                ':label'      => $label,
                ':email'      => $email,
                ':ip'         => $ip,
                ':ua'         => $ua,
            ]);
        } catch (\Throwable $e) { }
    }

    /* ===========================================================
       3) Timeout d’inactivité
       =========================================================== */

    /* ===========================================================
       5) Helpers d’authentification + rôles
       =========================================================== */

    /**
     * Retourne l’utilisateur courant en session, ou null si non connecté.
     *
     * @return array<string,mixed>|null
     */
    public static function currentUser(): ?array
    {
        return isset($_SESSION['user']) && \is_array($_SESSION['user'])
            ? $_SESSION['user']
            : null;
    }

    /**
     * Exige qu’un utilisateur soit connecté.
     *
     * En cas d’absence d’utilisateur en session, redirige vers la page /login.
     * À utiliser dans les contrôleurs pour protéger des routes.
     */
    public static function requireLogin(): void
    {
        if (!self::currentUser()) {
            \header('Location: ' . self::loginUrl());
            exit;
        }
    }

    /**
     * Exige un utilisateur authentifié ayant le rôle "admin".
     *
     * Utilisé pour protéger l’espace d’administration. En cas de rôle insuffisant,
     * renvoie un 403 sans redirection pour éviter les boucles.
     */
    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (($_SESSION['user']['role'] ?? '') !== 'admin') {
            \http_response_code(403);
            exit('Accès refusé');
        }
    }

    /**
     * Initialise les informations utilisateur dans la session lors d’une connexion réussie.
     *
     * On régénère systématiquement le session_id pour éviter la fixation de session.
     */
    public static function loginSet(int $uid, string $name, string $role = 'viewer', ?string $email = null): void
    {
        \session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => $uid,
            'name'  => $name,
            'role'  => $role,
            'email' => $email,
        ];
    }

    /**
     * Retire les informations utilisateur de la session.
     *
     * Utilisé lors de la déconnexion ou de certaines actions de sécurité.
     */
    public static function loginUnset(): void
    {
        $_SESSION['user'] = null;
        unset($_SESSION['user']);
    }

    /* ===========================================================
       6) Protection CSRF
       =========================================================== */

    /**
     * Retourne un token CSRF stocké en session (créé si besoin).
     *
     * Token global à la session : les formulaires doivent l’inclure
     * et le renvoyer dans leurs POST pour être acceptés.
     */
    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = \bin2hex(\random_bytes(32));
        }
        return (string) $_SESSION['csrf'];
    }

    /**
     * Vérifie la validité d’un token CSRF par rapport à la session.
     *
     * Utilise hash_equals pour éviter les comparaisons vulnérables au timing.
     */
    public static function csrfCheck(?string $token): bool
    {
        return \is_string($token)
            && isset($_SESSION['csrf'])
            && \hash_equals((string) $_SESSION['csrf'], $token);
    }

    /* ===========================================================
       7) Hooks de logs (succès / déconnexion)
       =========================================================== */

    /**
     * Journalise une connexion réussie dans les logs techniques et fonctionnels.
     *
     * - error_log() pour les analyses rapides ;
     * - table auth_activity pour les audits / exports.
     */
    public static function logLoginSuccess(): void
    {
        if (isset($_SESSION['user']) && \is_array($_SESSION['user'])) {
            $name   = self::userLabelFromArray($_SESSION['user']);
            $email  = $_SESSION['user']['email'] ?? $_SESSION['user']['u_email'] ?? null;
            $label  = $email ? "$name ($email)" : $name;
            $userId = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
        } else {
            $label  = 'Utilisateur inconnu';
            $email  = null;
            $userId = null;
        }

        $ip = self::clientIp();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

        self::sessionLogEvent('Connexion réussie', $label, $ip);
        self::logAuthActivity('login_success', $userId, $label, $email, $ip, $ua);
    }

    /**
     * Journalise une déconnexion explicite de l’utilisateur.
     *
     * Utilisé côté AuthController::logout().
     */
    public static function logLogout(): void
    {
        if (isset($_SESSION['user']) && \is_array($_SESSION['user'])) {
            $name   = self::userLabelFromArray($_SESSION['user']);
            $email  = $_SESSION['user']['email'] ?? $_SESSION['user']['u_email'] ?? null;
            $label  = $email ? "$name ($email)" : $name;
            $userId = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
        } else {
            $label  = 'Utilisateur inconnu';
            $email  = null;
            $userId = null;
        }

        $ip = self::clientIp();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

        self::sessionLogEvent('Déconnexion manuelle', $label, $ip);
        self::logAuthActivity('logout', $userId, $label, $email, $ip, $ua);
    }

    /* ===========================================================
       8) Révocation des sessions
       =========================================================== */

    /**
     * Révoque les sessions et éventuels cookies persistants d’un utilisateur.
     *
     * Utilisé notamment lors des déconnexions globales ou changements sensibles
     * (mot de passe, email, etc.). Ici, on ne gère que les cookies côté front,
     * la suppression de sessions serveur éventuelles est à implémenter côté infra.
     */
    public static function revokeUserSessions(int $userId): void
    {
        // Si l’utilisateur révoqué est celui de la session actuelle,
        // on régénère le session_id pour éviter la réutilisation.
        if (\session_status() === \PHP_SESSION_ACTIVE
            && !empty($_SESSION['user']['id'])
            && (int) $_SESSION['user']['id'] === $userId
        ) {
            @\session_regenerate_id(true);
        }

        // Suppression du cookie "remember" si présent (auth persistante)
        $httpsLike = self::isHttpsLike();
        if (isset($_COOKIE['remember'])) {
            \setcookie('remember', '', [
                'expires'  => \time() - 3600,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $httpsLike,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            unset($_COOKIE['remember']);
        }
    }

    /* ===========================================================
       8.bis) Journal des changements de rôle (table logs)
    =========================================================== */

    /**
     * Enregistre un changement de rôle dans la table `logs`.
     *
     * Table `logs` attend au minimum :
     *  - log_id (PK)
     *  - action_type
     *  - actor_user_id
     *  - target_user_id
     *  - target_name
     *  - old_role
     *  - new_role
     *  - ip_address
     *  - created_at
     *
     * Utilisé par le contrôleur d’admin Users pour tracer les actions sensibles.
     */
    public static function logRoleChange(
        ?int $actorUserId,
        ?string $actorLabel,
        int $targetUserId,
        ?string $targetName,
        string $oldRole,
        string $newRole
    ): void {
        try {
            $pdo = Database::getConnection();
            if (!$pdo instanceof PDO) {
                return;
            }

            $ip = self::clientIp();

            $stmt = $pdo->prepare("
                INSERT INTO logs (
                    action_type,
                    actor_user_id,
                    target_user_id,
                    target_name,
                    old_role,
                    new_role,
                    ip_address,
                    created_at
                ) VALUES (
                    :action_type,
                    :actor_user_id,
                    :target_user_id,
                    :target_name,
                    :old_role,
                    :new_role,
                    :ip,
                    NOW()
                )
            ");
            $stmt->execute([
                ':action_type'    => 'role_change',
                ':actor_user_id'  => $actorUserId,
                ':target_user_id' => $targetUserId,
                ':target_name'    => $targetName,
                ':old_role'       => $oldRole,
                ':new_role'       => $newRole,
                ':ip'             => $ip,
            ]);
        } catch (\Throwable $e) {
            // On ne casse jamais l'action admin à cause du log
            \error_log('[logRoleChange] ' . $e->getMessage());
        }
    }

    /**
     * Enregistre une suppression d'utilisateur dans la table `logs`.
     * action_type = user_delete, old_role = rôle supprimé, new_role = 'deleted'.
     */
    public static function logUserDelete(
        ?int $actorUserId,
        ?string $actorLabel,
        int $targetUserId,
        ?string $targetName,
        string $oldRole
    ): void {
        try {
            $pdo = Database::getConnection();
            if (!$pdo instanceof PDO) {
                return;
            }

            $ip = self::clientIp();

            $stmt = $pdo->prepare("
                INSERT INTO logs (
                    action_type,
                    actor_user_id,
                    target_user_id,
                    target_name,
                    old_role,
                    new_role,
                    ip_address,
                    created_at
                ) VALUES (
                    'user_delete',
                    :actor_user_id,
                    :target_user_id,
                    :target_name,
                    :old_role,
                    'deleted',
                    :ip,
                    NOW()
                )
            ");
            $stmt->execute([
                ':actor_user_id'  => $actorUserId,
                ':target_user_id' => $targetUserId,
                ':target_name'    => $targetName,
                ':old_role'       => $oldRole,
                ':ip'             => $ip,
            ]);
        } catch (\Throwable $e) {
            \error_log('[logUserDelete] ' . $e->getMessage());
        }
    }


    /* ===========================================================
       9) Échec de connexion
       =========================================================== */

    /**
     * Journalise un échec de connexion (logs techniques + table auth_activity).
     *
     * Cette méthode est appelée même si l’utilisateur n’existe pas en base,
     * ce qui évite de révéler une information sur l’existence des comptes.
     */
    public static function logLoginFailure(string $email, ?string $ip = null): void
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $ip = $ip ?: self::clientIp();

        // Log technique minimal
        \error_log(\sprintf('[auth] LOGIN_FAIL email=%s ip=%s ua=%s', $email, $ip, $ua));

        // Log fonctionnel en base
        self::logAuthActivity('login_failure', null, null, $email, $ip, $ua);
    }
}
