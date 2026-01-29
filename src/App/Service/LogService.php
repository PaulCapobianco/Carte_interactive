<?php
// site_carte_interactive_refacto/src/App/Service/LogService.php
declare(strict_types=1);

namespace App\Service;

use PDO;
use Throwable;

/**
 * Service de journalisation centralisé.
 * Écrit les événements d'audit dans la table `logs`.
 *
 * Objectifs :
 * - avoir un point unique d’écriture dans la table `logs` ;
 * - encapsuler la logique d’obtention de l’IP effective ;
 * - ne jamais faire échouer le flux métier en cas de problème de log.
 */
final class LogService
{
    /** Connexion PDO utilisée pour toutes les insertions dans `logs`. */
    private PDO $pdo;

    /**
     * @param PDO|null $pdo Instance PDO optionnelle.
     *
     * Si aucune instance n’est fournie, le service tente d’utiliser
     * le helper global db() (compatibilité avec le code existant).
     *
     * Remarque : ce choix permet d’injecter proprement PDO dans les
     * nouveaux appels, tout en gardant le support du code legacy qui
     * repose sur une fonction globale db().
     */
    public function __construct(?PDO $pdo = null)
    {
        // Cas 1 : PDO injecté explicitement (cas recommandé dans le nouveau code)
        if ($pdo instanceof PDO) {
            $this->pdo = $pdo;
            return;
        }

        // Cas 2 : aucun PDO fourni → fallback sur le helper global db()
        // Permet de brancher ce service dans des scripts existants sans refacto lourde.
        if (\function_exists('db')) {
            $this->pdo = \db();
            return;
        }

        // Cas 3 : ni PDO, ni helper global → on signale un défaut de configuration
        throw new \RuntimeException('LogService nécessite un PDO ou le helper db()');
    }

    /**
     * Retourne l’adresse IP du client (IP “effective”).
     *
     * Utilise client_ip() si elle est définie (ex. security_headers.php),
     * sinon se replie sur REMOTE_ADDR.
     *
     * L’idée est de centraliser ici la résolution de l’IP de l’utilisateur
     * pour tous les logs, sans dupliquer cette logique dans chaque contrôleur.
     */
    public function effectiveIp(): string
    {
        // Si un helper global client_ip() existe, on lui délègue la résolution
        // (il peut gérer les proxys de confiance, X-Forwarded-For, etc.).
        if (\function_exists('client_ip')) {
            $ip = (string) \client_ip();
            if ($ip !== '') {
                return $ip;
            }
        }

        // Fallback : IP brute fournie par le serveur Web
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return $ip !== '' ? $ip : 'unknown';
    }

    /**
     * Enregistre une action dans la table `logs`.
     *
     * @param string      $actionType   Type d’action (ex. role_change, user_delete).
     * @param int|null    $actorUserId  ID de l’utilisateur à l’origine de l’action.
     * @param int|null    $targetUserId ID de l’utilisateur impacté (le cas échéant).
     * @param string|null $oldRole      Rôle avant modification.
     * @param string|null $newRole      Rôle après modification.
     * @param string|null $targetName   Nom affiché de la cible (pour lecture humaine).
     *
     * Ce schéma reste volontairement générique pour pouvoir logguer
     * plusieurs types d’événements d’audit sans changer la structure.
     */
    public function logAction(
        string $actionType,
        ?int $actorUserId,
        ?int $targetUserId = null,
        ?string $oldRole = null,
        ?string $newRole = null,
        ?string $targetName = null
    ): void {
        try {
            // Insertion d’un enregistrement d’audit dans la table `logs`.
            // Les champs old_role / new_role peuvent être null (ex. autre type d’action).
            $stmt = $this->pdo->prepare("
                INSERT INTO logs (
                    action_type,
                    actor_user_id,
                    target_user_id,
                    old_role,
                    new_role,
                    ip_address,
                    created_at,
                    target_name
                ) VALUES (
                    :action_type,
                    :actor_user_id,
                    :target_user_id,
                    :old_role,
                    :new_role,
                    :ip_address,
                    NOW(),
                    :target_name
                )
            ");

            $stmt->execute([
                'action_type'    => $actionType,
                'actor_user_id'  => $actorUserId,
                'target_user_id' => $targetUserId,
                'old_role'       => $oldRole,
                'new_role'       => $newRole,
                // IP calculée dynamiquement au moment du log
                'ip_address'     => $this->effectiveIp(),
                'target_name'    => $targetName,
            ]);
        } catch (Throwable $e) {
            // Le logging ne doit jamais interrompre le fonctionnement applicatif.
            // On loggue en best-effort dans error_log pour diagnostic serveur.
            @\error_log('[LogService::logAction] Erreur lors de l’insertion en base : ' . $e->getMessage());
        }
    }
}
