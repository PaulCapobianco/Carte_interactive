<?php
// site_carte_interactive_refacto/config/logs.php
declare(strict_types=1);

use PDO;
use App\Service\LogService;

// Autoload global du projet pour s'assurer que LogService (et ses dépendances)
// sont disponibles, même si ce fichier est inclus "isolément".
require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Fournit une instance unique de LogService (pattern singleton simple).
 *
 * La première invocation peut recevoir un PDO qui sera mémorisé pour
 * les appels suivants. Les appels ultérieurs ignorent le paramètre
 * et réutilisent l’instance déjà initialisée.
 *
 * Ce helper permet de centraliser la création de LogService et d'éviter
 * les new LogService() dispersés dans l'application.
 */
if (!function_exists('log_service')) {
    function log_service(?PDO $pdo = null): LogService
    {
        // Variable statique locale : partagée entre tous les appels à log_service()
        // pendant la durée du process PHP (requête HTTP).
        static $svc = null;

        // Si le service a déjà été instancié, on le renvoie tel quel
        // (le PDO injecté lors du premier appel reste utilisé).
        if ($svc instanceof LogService) {
            return $svc;
        }

        // Première initialisation : on crée le service de logs avec le PDO fourni.
        // Si $pdo est null, c'est au constructeur de LogService de gérer ce cas.
        $svc = new LogService($pdo);
        return $svc;
    }
}

/**
 * Point d’entrée unique pour récupérer l’adresse IP effective.
 *
 * - Utilise en priorité LogService::effectiveIp().
 * - En cas d’erreur, tente un repli sur un éventuel helper client_ip().
 * - À défaut, retourne REMOTE_ADDR ou "unknown".
 *
 * L'idée est de fournir un point d'accès cohérent pour la notion d'IP client,
 * en tenant compte des proxys éventuels (X-Forwarded-For, etc.), tout en
 * restant robuste en cas de configuration partielle.
 */
if (!function_exists('effective_ip')) {
    function effective_ip(): string
    {
        try {
            // On délègue la logique de calcul d'IP "réelle" au service de logs.
            return log_service()->effectiveIp();
        } catch (\Throwable $e) {
            // En cas de souci (service non initialisé, erreur interne, etc.),
            // on tente un repli sur un helper global éventuel.
            if (\function_exists('client_ip')) {
                $ip = (string) \client_ip();
                if ($ip !== '') {
                    return $ip;
                }
            }
            // Dernier repli : l'adresse vue par le serveur web.
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            return $ip !== '' ? $ip : 'unknown';
        }
    }
}

/**
 * Journalise en base une action d’administration (table logs).
 *
 * Signature conservée pour compatibilité ascendante :
 *   log_action(PDO $pdo, string $action_type, ?int $actor_user_id, ...)
 *
 * En cas d’erreur lors de l’écriture en base, l’exception est
 * interceptée et simplement remontée dans les logs PHP afin de ne
 * pas perturber le flux applicatif.
 *
 * Ce helper agit comme une façade : les contrôleurs/appels historiques
 * continuent à utiliser cette fonction procédurale, tandis que la logique
 * métier réelle est concentrée dans App\Service\LogService.
 */
if (!function_exists('log_action')) {
    function log_action(
        PDO $pdo,
        string $action_type,
        ?int $actor_user_id,
        ?int $target_user_id = null,
        ?string $old_role = null,
        ?string $new_role = null,
        ?string $target_name = null
    ): void {
        try {
            // Délégation complète au service de logs qui gère la structure
            // de la table, la validation et l'enrichissement des données.
            log_service($pdo)->logAction(
                $action_type,
                $actor_user_id,
                $target_user_id,
                $old_role,
                $new_role,
                $target_name
            );
        } catch (\Throwable $e) {
            // On loggue l'erreur côté PHP sans interrompre le traitement utilisateur.
            // Cela évite qu'un problème de logging casse un flux métier critique.
            @\error_log('[log_action helper] Erreur lors de l’insertion en base : ' . $e->getMessage());
        }
    }
}
