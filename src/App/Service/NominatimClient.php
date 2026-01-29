<?php
// site_carte_interactive_refacto/src/App/Service/NominatimClient.php
declare(strict_types=1);

namespace App\Service;

/**
 * Client minimal pour l’API Nominatim d’OpenStreetMap.
 *
 * - Centralise la gestion de l’email de contact (obligatoire côté Nominatim).
 * - Applique un throttle simple (~1 requête / seconde) pour respecter la politique d’usage.
 * - Fournit des helpers pour le géocodage structuré et libre, retournant des données
 *   déjà normalisées (lat/lng float, display_name).
 *
 * Ce client n’a volontairement pas de dépendance externe (Guzzle, etc.) pour rester
 * utilisable sur des environnements PHP simples, en s’appuyant uniquement sur cURL.
 */
final class NominatimClient
{
    /** Adresse email transmise à Nominatim (identification / contact). */
    private string $email;

    /**
     * @param string|null $email Email de contact utilisé dans les requêtes.
     *                           Si null, tentative de détection via les variables d’environnement.
     *
     * L’email est un paramètre obligatoire pour Nominatim (champ "email" dans la query),
     * il permet aux mainteneurs d’OSM de contacter l’émetteur en cas d’abus / problème.
     */
    public function __construct(?string $email = null)
    {
        $this->email = $email ?? $this->detectEmail();
    }

    /**
     * Détermine l’email à utiliser pour les appels Nominatim.
     *
     * Ordre de priorité :
     *  - variable d’env NOMINATIM_EMAIL
     *  - variable d’env GMAIL_USERNAME
     *  - valeur de secours générique.
     *
     * On passe par une closure locale pour ne pas imposer de dépendance à une
     * classe Env spécifique ; on reste compatible avec un éventuel helper global env().
     */
    private function detectEmail(): string
    {
        $env = function (string $k, $default = null) {
            if (\function_exists('env')) {
                $v = \env($k, null);
                return $v === null ? $default : $v;
            }
            $v = \getenv($k);
            return ($v === false || $v === null) ? $default : $v;
        };

        $mail = (string) $env('NOMINATIM_EMAIL', '');
        if ($mail !== '') {
            return $mail;
        }

        $mail = (string) $env('GMAIL_USERNAME', '');
        if ($mail !== '') {
            return $mail;
        }

        // Valeur par défaut en dernier recours.
        // À adapter si l’application dispose d’une adresse technique dédiée.
        return 'noreply.carte.interactive@gmail.com';
    }

    /**
     * Retourne l’email effectivement utilisé pour les appels HTTP.
     *
     * Utile principalement pour le debug ou les pages d’info système.
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * Effectue un appel HTTP GET sur une URL HTTPS et décode la réponse JSON.
     *
     * @param string $url URL complète (doit être une URL HTTPS valide).
     *
     * @return array<mixed>|null Tableau associatif décodé ou null en cas d’erreur
     *                           (URL invalide, HTTP != 200, JSON invalide…).
     *
     * Cette méthode encapsule :
     * - les options cURL "safe" (timeout, verification SSL, user-agent spécifique, IPv4) ;
     * - un usleep simple pour limiter le débit des requêtes ;
     * - la gestion des erreurs (on renvoie null plutôt qu’une exception).
     */
    public function curlJson(string $url): ?array
    {
        // On ne fait la requête que si l’URL est valide et en HTTPS (exigence Nominatim).
        if (!\filter_var($url, \FILTER_VALIDATE_URL) || !\preg_match('~^https://~i', $url)) {
            return null;
        }

        // User-Agent recommandé par Nominatim (avec contact).
        $ua = 'CarteInteractive/1.0 (+contact: ' . $this->email . ')';

        $ch = \curl_init($url);
        \curl_setopt_array($ch, [
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_CONNECTTIMEOUT => 8,
            \CURLOPT_TIMEOUT        => 8,
            \CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Accept-Language: fr-FR,fr;q=0.9',
            ],
            \CURLOPT_USERAGENT      => $ua,
            \CURLOPT_IPRESOLVE      => \CURL_IPRESOLVE_V4, // évite certains soucis IPv6 sur hébergements mutualisés
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        // Throttle approximatif : ~1 requête / seconde.
        // Nominatim impose une limitation de débit ; ceci évite d’enchaîner
        // trop rapidement les appels dans des scripts batch.
        \usleep(1_100_000);

        $resp = \curl_exec($ch);
        $err  = \curl_error($ch);
        $code = (int) \curl_getinfo($ch, \CURLINFO_HTTP_CODE);
        \curl_close($ch);

        // En cas d’erreur réseau, HTTP non 200 ou corps vide, on renvoie null.
        if ($err || $code !== 200 || !$resp) {
            return null;
        }

        $data = \json_decode($resp, true);
        return \is_array($data) ? $data : null;
    }

    /**
     * Géocodage structuré : rue / ville / code postal / pays.
     *
     * @param string $street  Rue et numéro.
     * @param string $city    Ville.
     * @param string $postal  Code postal.
     * @param string $country Pays (par défaut "France").
     *
     * @return array{lat: float, lng: float, display_name: string}|null
     *         Coordonnées arrondies + libellé retourné par Nominatim, ou null si non trouvé.
     *
     * Cette méthode privilégie la France (countrycodes=fr) et demande un seul résultat
     * (limit=1). Le but est de récupérer un point "le plus probable", pas une liste.
     */
    public function geocodeStructured(string $street, string $city, string $postal, string $country = 'France'): ?array
    {
        $base = 'https://nominatim.openstreetmap.org/search';

        // Construction de la query string RFC3986, avec champs dédiés de Nominatim
        $qs = \http_build_query([
            'format'         => 'jsonv2',
            'limit'          => 1,
            'addressdetails' => 1,
            'country'        => $country,
            'countrycodes'   => 'fr',
            'street'         => $street,
            'city'           => $city,
            'postalcode'     => $postal,
            'email'          => $this->email,
        ], '', '&', \PHP_QUERY_RFC3986);

        $d = $this->curlJson($base . '?' . $qs);
        if (!\is_array($d) || empty($d[0]['lat']) || empty($d[0]['lon'])) {
            return null;
        }

        // On arrondit les coordonnées pour limiter le bruit dans la base (8 décimales suffisent).
        return [
            'lat'          => \round((float) $d[0]['lat'], 8),
            'lng'          => \round((float) $d[0]['lon'], 8),
            'display_name' => $d[0]['display_name'] ?? '',
        ];
    }

    /**
     * Géocodage libre à partir d’une chaîne unique.
     *
     * @param string $q Requête libre (adresse complète, lieu, etc.).
     *
     * @return array{lat: float, lng: float, display_name: string}|null
     *         Coordonnées arrondies + libellé retourné par Nominatim, ou null si non trouvé.
     *
     * Utile comme fallback lorsque le géocodage structuré ne donne rien : on envoie
     * l’adresse complète en une seule chaîne et on laisse Nominatim parser.
     */
    public function geocodeFree(string $q): ?array
    {
        $base = 'https://nominatim.openstreetmap.org/search';

        // Requête minimale : format JSON, limit=1, paramètre "q" texte libre.
        $qs = \http_build_query([
            'format' => 'jsonv2',
            'limit'  => 1,
            'q'      => $q,
            'email'  => $this->email,
        ], '', '&', \PHP_QUERY_RFC3986);

        $d = $this->curlJson($base . '?' . $qs);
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
