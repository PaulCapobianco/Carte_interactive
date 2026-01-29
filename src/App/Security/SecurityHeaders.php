<?php
// site_carte_interactive_refacto/src/App/Security/SecurityHeaders.php
declare(strict_types=1);

namespace App\Security;

use App\Security\IpResolver;

final class SecurityHeaders
{
    // Indique si la configuration de sécurité a déjà été appliquée
    // (évite d’envoyer les en-têtes plusieurs fois dans le même cycle de vie).
    private static bool $booted = false;

    // Adresse IP effective du client, résolue une fois au boot.
    private static string $clientIp = 'unknown';

    // Liste des proxies considérés comme "de confiance" pour l’analyse des en-têtes X-Forwarded-*.
    private static array $trustedProxies = [];

    /**
     * Point d’entrée : initialise la politique de sécurité HTTP et la détection IP.
     *
     * Ordre des opérations :
     *  1. Chargement de la configuration IP (CIDR autorisés, proxies de confiance, debug).
     *  2. Résolution de l’IP effective du client.
     *  3. Application éventuelle du filtrage IP (403 si non autorisé).
     *  4. Application des réglages de session, security headers, CSP et contrôle des méthodes.
     */
    public static function boot(): void
    {
        if (self::$booted) {
            // Garantit que l’initialisation ne sera effectuée qu’une seule fois par requête.
            return;
        }
        self::$booted = true;

        $allowedCidrs          = IpResolver::loadAllowedCidrs();
        $trustedProxies        = IpResolver::loadTrustedProxies();
        $debugIpBlock          = IpResolver::loadDebugIpBlock();
        self::$trustedProxies  = $trustedProxies;

        // Résolution de l’adresse IP effective (en tenant compte éventuellement des proxies de confiance).
        $clientIp = IpResolver::resolveClientIp($trustedProxies);
        self::$clientIp = $clientIp;

        // Exposition pour le code existant qui lit la valeur globale (rétro-compatibilité).
        $GLOBALS['CLIENT_IP_EFFECTIVE'] = $clientIp;
        $GLOBALS['TRUSTED_PROXIES']     = $trustedProxies;

        // Filtrage par IP uniquement si ALLOWED_CIDRS est défini.
        // Si non défini, aucune restriction d’origine IP n’est appliquée.
        if ($allowedCidrs !== null && !IpResolver::ipInCidrs($clientIp, $allowedCidrs)) {
            self::denyIp($clientIp, $debugIpBlock);
            return;
        }

        $httpsLike = self::isHttpsLike();

        // Paramètres de session à appliquer avant tout démarrage de session.
        self::applySessionSettings($httpsLike);
        // En-têtes de sécurité "classiques" (X-Frame-Options, HSTS, etc.).
        self::applySecurityHeaders($httpsLike);
        // Politique CSP avec nonce exposé via $GLOBALS['CSP_NONCE'].
        self::applyCsp();
        // Filtrage simple des méthodes HTTP acceptées.
        self::guardMethods();
    }

    /**
     * Retourne l’adresse IP effective détectée pour le client.
     *
     * Méthode de convenance afin d’éviter que les contrôleurs ne relisent
     * directement $_SERVER ou les variables globales.
     */
    public static function clientIp(): string
    {
        return self::$clientIp !== '' ? self::$clientIp : 'unknown';
    }

    /**
     * =========================
     *  Config ALLOWED / PROXY
     * =========================
     */

    /**
     * Répond 403 pour une IP non autorisée.
     * En mode debug, expose les en-têtes réseau pour faciliter le diagnostic.
     *
     * Attention : cette méthode termine la requête via exit().
     */
    private static function denyIp(string $clientIp, bool $debug): void
    {
        $xffOrig = (string) ($_SERVER['HTTP_X_ORIGINAL_FORWARDED_FOR'] ?? '');
        $xffRaw  = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        $xriRaw  = (string) ($_SERVER['HTTP_X_REAL_IP'] ?? '');

        \http_response_code(403);
        \header('Content-Type: text/plain; charset=utf-8');

        if ($debug) {
            // En mode debug, on renvoie également des en-têtes HTTP d’aide au diagnostic.
            \header('X-Debug-Client-IP: ' . ($clientIp ?: ''));
            \header('X-Debug-XFF: ' . ($xffRaw ?: '(vide)'));
            \header('X-Debug-XORIG: ' . ($xffOrig ?: '(vide)'));
            \header('X-Debug-Real-IP: ' . ($xriRaw ?: '(vide)'));

            echo "Accès refusé (IP non autorisée)\n\n";
            echo "=== DEBUG ===\n";
            echo "Client IP retenue : " . ($clientIp ?: '(vide)') . "\n";
            echo "X-Forwarded-For   : " . ($xffRaw ?: '(vide)') . "\n";
            echo "X-Orig-Forw-For   : " . ($xffOrig ?: '(vide)') . "\n";
            echo "X-Real-IP         : " . ($xriRaw ?: '(vide)') . "\n\n";
            echo "Ajoute-la dans ALLOWED_CIDRS (dans le .env) :\n";
            if ($clientIp) {
                if (IpResolver::isIPv4($clientIp)) {
                    echo '    "' . $clientIp . "\"\n";
                    echo 'ou un bloc si elle varie : "' . \preg_replace('/\.\d+$/', '.0', $clientIp) . "/24\"\n";
                } else {
                    echo '    "' . $clientIp . "\"\n";
                    echo "ou un préfixe IPv6 (ex. /64) : \"PREFIX::/64\"\n";
                }
            } else {
                echo "    (aucune IP détectée)\n";
            }
        } else {
            echo "Accès refusé.";
        }

        exit;
    }

    /**
     * =========================
     *  HTTPS-like ?
     * =========================
     */

    /**
     * Détermine si la requête est servie en HTTPS ou via un proxy HTTPS.
     *
     * Utilisé principalement pour décider de l’activation de HSTS
     * et du flag "secure" sur les cookies.
     */
    private static function isHttpsLike(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    /**
     * =========================
     *  Session
     * =========================
     */

    /**
     * Applique une configuration de session renforcée (cookies, SameSite, etc.).
     *
     * Cette méthode ne démarre pas la session ; elle ajuste uniquement les ini_set()
     * afin que le prochain session_start() bénéficie de ces paramètres.
     */
    private static function applySessionSettings(bool $httpsLike): void
    {
        @\ini_set('session.use_strict_mode', '1');
        @\ini_set('session.use_only_cookies', '1');
        @\ini_set('session.cookie_httponly', '1');
        @\ini_set('session.cookie_secure', $httpsLike ? '1' : '0');
        @\ini_set('session.cookie_samesite', 'Lax');
        @\ini_set('session.sid_length', '48');
        @\ini_set('session.sid_bits_per_character', '6');
    }

    /**
     * =========================
     *  Headers classiques
     * =========================
     */

    /**
     * Envoie les en-têtes HTTP de base : cache, XSS, HSTS, etc.
     *
     * Ces en-têtes sont globaux à toute l’application et posés dès le début
     * du cycle de requête pour garantir que rien d’autre ne les écrase.
     */
    private static function applySecurityHeaders(bool $httpsLike): void
    {
        @\ini_set('expose_php', '0');
        @\header_remove('X-Powered-By');

        \header('Content-Type: text/html; charset=UTF-8');
        \header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        \header('Pragma: no-cache');

        \header('X-XSS-Protection: 1; mode=block');
        \header('X-Content-Type-Options: nosniff');
        \header('X-Frame-Options: DENY');
        \header('X-Permitted-Cross-Domain-Policies: none');
        \header('X-Download-Options: noopen');
        \header('X-Robots-Tag: noindex, nofollow');
        \header('Referrer-Policy: no-referrer');
        if ($httpsLike) {
            \header('Cross-Origin-Opener-Policy: same-origin');
            \header('Cross-Origin-Resource-Policy: same-origin');
        }
        \header('Permissions-Policy: geolocation=(), microphone=(), camera=(), browsing-topics=()');

        if ($httpsLike) {
            // HSTS appliqué uniquement si la requête est déjà en HTTPS.
            \header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        }
    }

    /**
     * =========================
     *  CSP + nonce (Leaflet / OSM)
     * =========================
     */

    /**
     * Applique une politique CSP stricte avec nonce pour les scripts.
     *
     * Le nonce est exposé via $GLOBALS['CSP_NONCE'] pour que les vues
     * puissent le réutiliser dans les balises <script>.
     */
    private static function applyCsp(): void
    {
        if (!isset($GLOBALS['CSP_NONCE'])) {
            $GLOBALS['CSP_NONCE'] = \rtrim(\strtr(\base64_encode(\random_bytes(16)), '+/', '-_'), '=');
        }
        $nonce = (string) ($GLOBALS['CSP_NONCE'] ?? '');

        // Liste des hôtes autorisés pour les tuiles OpenStreetMap.
        $osmHosts    = ['https://tile.openstreetmap.org', 'https://*.tile.openstreetmap.org'];
        $osmHostsStr = \implode(' ', $osmHosts);

        $cspParts = [
            "default-src 'self'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
            "form-action 'self'",

            "img-src 'self' data: " . $osmHostsStr,

            // Tous les scripts inline doivent utiliser le nonce CSP ; aucune tolérance 'unsafe-inline'.
            "script-src 'self' 'nonce-" . $nonce . "'",

            "style-src  'self' 'unsafe-inline'",

            "font-src   'self' data:",

            "connect-src 'self'",

            "object-src 'none'",
            "media-src 'self'",
        ];

        \header('Content-Security-Policy: ' . \implode('; ', $cspParts));
    }

    /**
     * =========================
     *  Contrôle des méthodes HTTP
     * =========================
     */

    /**
     * Limite les méthodes HTTP acceptées à un sous-ensemble attendu.
     *
     * Cela permet de rejeter des méthodes exotiques (PUT, DELETE, TRACE, …)
     * qui ne sont pas gérées par l’application, réduisant la surface d’attaque.
     */
    private static function guardMethods(): void
    {
        $allowed = ['GET', 'POST', 'HEAD', 'OPTIONS'];
        $method  = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!\in_array($method, $allowed, true)) {
            \http_response_code(405);
            exit('Méthode HTTP non autorisée.');
        }
    }
}
