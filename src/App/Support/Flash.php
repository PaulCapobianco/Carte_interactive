<?php
// site_carte_interactive_refacto/src/App/Support/Flash.php
declare(strict_types=1);

namespace App\Support;

/**
 * Gestion très simple des messages flash en session.
 *
 * Principe :
 * - on stocke les messages dans $_SESSION['flash'][$type] (succès, erreur, etc.) ;
 * - le message est lu une fois via get() puis immédiatement supprimé
 *   (pattern "write once, read once").
 *
 * Important :
 * - La session doit être démarrée avant tout appel à set() ou get().
 * - Ce helper ne gère pas plusieurs messages par type : un type = un message.
 */
final class Flash
{
    /**
     * Clé racine utilisée dans $_SESSION pour stocker les messages.
     *
     * Structure :
     * $_SESSION['flash'] = [
     *     'ok'    => 'Enregistrement effectué.',
     *     'error' => 'Une erreur est survenue.',
     * ];
     */
    private const SESSION_KEY = 'flash';

    /**
     * Stocke un message flash en session, indexé par son type.
     *
     * Exemple d’usage :
     *   Flash::set('ok', 'Enregistrement effectué.');
     *   Flash::set('error', 'Une erreur est survenue.');
     *
     * La session doit être démarrée en amont.
     *
     * Remarques :
     * - si un message existe déjà pour ce type, il sera écrasé ;
     * - ce choix simplifie l’API pour les cas d’usage classiques (un seul message
     *   de succès ou d’erreur à afficher après une action).
     */
    public static function set(string $type, string $message): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            // On remonte une exception explicite plutôt que de faire un "fail silencieux"
            // afin d’éviter les bugs difficiles à diagnostiquer.
            throw new \RuntimeException('La session doit être démarrée avant d’utiliser Flash.');
        }

        // Initialisation de la structure si nécessaire
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }

        // Stockage/écrasement du message pour le type donné
        $_SESSION[self::SESSION_KEY][$type] = $message;
    }

    /**
     * Récupère puis supprime un message flash pour un type donné.
     *
     * @param string $type Clé du message (ex. "ok", "error").
     * @return string|null Message associé ou null s’il n’existe pas
     *                     ou si la session n’est pas active.
     *
     * Comportement :
     * - lecture destructrice : une fois récupéré, le message n’est plus disponible ;
     * - si aucun message n’est défini pour ce type, on renvoie null.
     */
    public static function get(string $type): ?string
    {
        // Si la session n’est pas active, on ne tente pas d’accéder à $_SESSION
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }

        // Vérification de l’existence de la structure et de la clé demandée
        if (
            !isset($_SESSION[self::SESSION_KEY]) ||
            !is_array($_SESSION[self::SESSION_KEY]) ||
            !array_key_exists($type, $_SESSION[self::SESSION_KEY])
        ) {
            return null;
        }

        // Récupération du message puis suppression pour respecter le pattern "flash"
        $msg = $_SESSION[self::SESSION_KEY][$type];
        unset($_SESSION[self::SESSION_KEY][$type]);

        return $msg;
    }
}
