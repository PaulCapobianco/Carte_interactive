<?php
// site_carte_interactive_refacto/src/App/Support/GeoClient.php
declare(strict_types=1);

namespace App\Support;

/**
 * Client utilitaire pour les opérations de géocodage basées sur Nominatim.
 *
 * Rôles principaux :
 * - centraliser la configuration d’accès (email de contact, env) ;
 * - fournir quelques helpers de normalisation (CP, libellé de rue) ;
 * - encapsuler les appels HTTP JSON vers l’API Nominatim (avec throttle et sécurité).
 *
 * Cette classe est statique : elle ne maintient pas d’état applicatif entre les appels,
 * à part la lecture ponctuelle des variables d’environnement.
 */
final class GeoClient
{
    /* -------- Helpers ENV -------- */

    /**
     * Récupère une variable d'environnement.
     * Utilise en priorité une éventuelle fonction globale env(), puis getenv().
     *
     * @param string $key     Nom de la variable d’environnement
     * @param mixed  $default Valeur renvoyée si la variable n’est pas définie
     * @return mixed          Valeur brute ou $default si absente
     */
    private static function env(string $key, $default = null)
    {
        // Compat : si une fonction globale env() existe (ex. framework maison),
        // on la privilégie pour rester cohérent avec le reste du code.
        if (\function_exists('env')) {
            $v = env($key, null);
            return $v === null ? $default : $v;
        }

        // Fallback : variables d’environnement système
        $v = \getenv($key);
        return ($v === false || $v === null) ? $default : $v;
    }

    /**
     * Adresse email de contact à fournir à Nominatim (politique OSM).
     * - NOMINATIM_EMAIL si défini
     * - sinon GMAIL_USERNAME
     * - sinon email de secours générique
     *
     * Nominatim exige un moyen de contact pour signaler les abus. On essaie donc
     * d’exposer une adresse configurée au plus proche du projet.
     */
    private static function nominatimEmail(): string
    {
        $mail = (string) self::env('NOMINATIM_EMAIL', '');
        if ($mail !== '') {
            return $mail;
        }

        $mail = (string) self::env('GMAIL_USERNAME', '');
        if ($mail !== '') {
            return $mail;
        }

        // Dernier recours : adresse “technique” par défaut
        return 'noreply.carte.interactive@gmail.com';
    }

    /* -------- Normalisations -------- */

    /**
     * Normalise un code postal français : conserve uniquement les chiffres (max 5 caractères).
     *
     * Exemple :
     *  - "13001 Marseille" -> "13001"
     *  - " 97 100 "        -> "97100" puis tronqué à "97100"
     */
    public static function normalizePostalCode(string $cp): string
    {
        // Supprime tout ce qui n’est pas un chiffre
        $cp = \preg_replace('/\D+/', '', $cp);
        // On limite à 5 caractères pour rester dans le format CP français classique
        return \substr($cp, 0, 5);
    }

    /**
     * Normalise grossièrement un libellé de rue français (abréviations, espaces).
     *
     * Objectif :
     * - homogénéiser les abréviations les plus courantes (av., bd, rte, etc.) ;
     * - réduire les espaces multiples ;
     * afin d’améliorer la qualité du géocodage.
     */
    public static function normalizeFrenchStreet(string $s): string
    {
        $s = \trim($s);
        if ($s === '') {
            return $s;
        }

        // Mapping d’abréviations courantes vers leurs formes complètes
        $patterns = [
            '/\bav(?:\.)?\b/iu'   => 'Avenue',
            '/\bbd(?:\.)?\b/iu'   => 'Boulevard',
            '/\brte(?:\.)?\b/iu'  => 'Route',
            '/\brn\b/iu'          => 'Route',
            '/\brd(?:\.)?\b/iu'   => 'Rond-Point',
            '/\bpl(?:\.)?\b/iu'   => 'Place',
            '/\brue\b/iu'         => 'Rue',
            '/\bimp(?:\.)?\b/iu'  => 'Impasse',
            '/\bst(?:\.)?\b/iu'   => 'Saint',
            '/\bste(?:\.)?\b/iu'  => 'Sainte',
            '/\ball(?:\.)?\b/iu'  => 'Allée',
            '/\bchem(?:\.)?\b/iu' => 'Chemin',
        ];

        // Application des remplacements, en restant tolérant aux erreurs de preg_replace
        foreach ($patterns as $re => $to) {
            $res = \preg_replace($re, $to, $s);
            if ($res !== null) {
                $s = $res;
            }
        }

        // Normalisation des espaces (pas de doubles espaces)
        $res = \preg_replace('/\s{2,}/u', ' ', $s);
        return $res !== false && $res !== null ? $res : $s;
    }

    /* -------- HTTP JSON interne -------- */

    /**
     * Appel HTTP GET vers une API JSON avec cURL.
     * - impose HTTPS
     * - vérifie le certificat TLS
     * - retourne un tableau associatif ou null en cas d’erreur
     *
     * Cette méthode est volontairement générique mais pensée pour Nominatim :
     * - user-agent explicite (incluant l’email de contact) ;
     * - résolution IPv4 forcée pour contourner certains soucis IPv6.
     */
    private static function curlJson(string $url): ?array
    {
        // Refuse les URL non valides ou non HTTPS
        if (!\filter_var($url, FILTER_VALIDATE_URL) || !\preg_match('~^https://~i', $url)) {
            return null;
        }

        $ua = 'CarteInteractive/1.0 (+contact: ' . self::nominatimEmail() . ')';

        $ch = \curl_init($url);
        \curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Accept-Language: fr-FR,fr;q=0.9',
            ],
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        // Laisse un délai entre deux appels (respect des conditions Nominatim)
        // ~1 requête par seconde pour éviter de surcharger l’API publique.
        \usleep(1_100_000); // ~1 requête / seconde

        $resp = \curl_exec($ch);
        $err  = \curl_error($ch);
        $code = (int) \curl_getinfo($ch, CURLINFO_HTTP_CODE);
        \curl_close($ch);

        // En cas d'erreur réseau / HTTP / réponse vide, on renvoie null
        if ($err || $code !== 200 || !$resp) {
            return null;
        }

        // Décodage JSON en tableau associatif
        $data = \json_decode($resp, true);
        return \is_array($data) ? $data : null;
    }

    /* -------- Géocodage Nominatim -------- */

    /**
     * Géocodage structuré via Nominatim.
     *
     * @param string $street  Rue et numéro
     * @param string $city    Ville
     * @param string $postal  Code postal
     * @param string $country Pays (par défaut "France")
     *
     * @return array{lat:float,lng:float,display_name:string}|null
     *         Tableau contenant latitude/longitude (float) et le display_name
     *         retourné par Nominatim, ou null si aucun résultat exploitable.
     */
    public static function geocodeStructured(
        string $street,
        string $city,
        string $postal,
        string $country = 'France'
    ): ?array {
        $base = 'https://nominatim.openstreetmap.org/search';

        // Paramétrage de la requête Nominatim avec les champs structurés
        $qs = \http_build_query([
            'format'         => 'jsonv2',
            'limit'          => 1,
            'addressdetails' => 1,
            'country'        => $country,
            'countrycodes'   => 'fr',
            'street'         => $street,
            'city'           => $city,
            'postalcode'     => $postal,
            'email'          => self::nominatimEmail(),
        ], '', '&', PHP_QUERY_RFC3986);

        $d = self::curlJson($base . '?' . $qs);
        if (!\is_array($d) || empty($d[0]['lat']) || empty($d[0]['lon'])) {
            return null;
        }

        // On arrondit à 8 décimales, ce qui est largement suffisant pour une carte web
        return [
            'lat'          => \round((float) $d[0]['lat'], 8),
            'lng'          => \round((float) $d[0]['lon'], 8),
            'display_name' => $d[0]['display_name'] ?? '',
        ];
    }

    /**
     * Géocodage libre via Nominatim à partir d’une chaîne complète.
     *
     * @param string $query Chaîne libre (adresse complète, nom de lieu, etc.)
     *
     * @return array{lat:float,lng:float,display_name:string}|null
     *         Résultat unique (lat/lng/display_name) ou null si pas de match.
     */
    public static function geocodeFree(string $query): ?array
    {
        $base = 'https://nominatim.openstreetmap.org/search';

        // Requête “full-text” sur un champ q unique, plus permissif
        $qs = \http_build_query([
            'format' => 'jsonv2',
            'limit'  => 1,
            'q'      => $query,
            'email'  => self::nominatimEmail(),
        ], '', '&', PHP_QUERY_RFC3986);

        $d = self::curlJson($base . '?' . $qs);
        if (!\is_array($d) || empty($d[0]['lat']) || empty($d[0]['lon'])) {
            return null;
        }

        return [
            'lat'          => \round((float) $d[0]['lat'], 8),
            'lng'          => \round((float) $d[0]['lon'], 8),
            'display_name' => $d[0]['display_name'] ?? '',
        ];
    }
}
