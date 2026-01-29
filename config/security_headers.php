<?php
// site_carte_interactive_refacto/config/security_headers.php
declare(strict_types=1);

use App\Security\SecurityHeaders;

// Initialisation des en-têtes de sécurité HTTP (CSP, HSTS, etc.)
// Cette méthode doit être appelée le plus tôt possible dans le cycle de vie
// de la requête pour s'assurer que tous les headers critiques (CSP, HSTS,
// X-Frame-Options, etc.) sont bien envoyés avant tout output HTML.
SecurityHeaders::boot();

/**
 * Retourne l’adresse IP effective du client.
 *
 * Sert de point d’entrée unique pour la récupération de l’IP
 * (journaux, traces de sécurité, etc.).
 *
 * L'implémentation réelle (prise en compte de reverse proxy, X-Forwarded-For,
 * allowlist, etc.) est déléguée à App\Security\SecurityHeaders::clientIp().
 * Utiliser toujours cette fonction plutôt que d'accéder directement à
 * $_SERVER['REMOTE_ADDR'] pour garder une logique cohérente et centralisée.
 */
if (!function_exists('client_ip')) {
    function client_ip(): string
    {
        return SecurityHeaders::clientIp();
    }
}

/**
 * Retourne le nonce CSP courant pour les balises <script nonce="...">.
 *
 * Le nonce est généré en amont (SecurityHeaders::boot) et stocké
 * dans $GLOBALS['CSP_NONCE'].
 *
 * Utilisation typique dans les vues :
 *   <script nonce="<?= htmlspecialchars(csp_nonce(), ENT_QUOTES) ?>"></script>
 *
 * Cela permet d'autoriser dynamiquement certains scripts inline tout en
 * conservant une politique CSP restrictive (interdiction du 'unsafe-inline').
 */
if (!function_exists('csp_nonce')) {
    function csp_nonce(): string
    {
        return (string) ($GLOBALS['CSP_NONCE'] ?? '');
    }
}
