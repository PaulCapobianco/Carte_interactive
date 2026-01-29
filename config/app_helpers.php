<?php
// site_carte_interactive_refacto/config/app_helpers.php
declare(strict_types=1);

use App\Support\Flash;

/* ======================
 *  Gestion des messages flash
 * ====================== */

// Initialise le container de messages flash dans la session si absent
// On s'assure d'avoir toujours un tableau, ce qui simplifie la logique côté classe Flash
if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
    $_SESSION['flash'] = [];
}

/**
 * Enregistre un message flash dans la session.
 *
 * @param string $type Type de message (success, error, info, warning, etc.)
 * @param string $msg  Contenu lisible par l'utilisateur
 *
 * Wrapper applicatif autour de Flash::set() pour éviter de faire appel
 * directement à la classe dans les vues ou les contrôleurs.
 */
function flash_set(string $type, string $msg): void {
    Flash::set($type, $msg);
}

/**
 * Récupère et supprime un message flash.
 *
 * @param string $type Type de message attendu
 * @return string|null Le message s'il existe, null sinon
 *
 * Une fois lu, le message n'est plus disponible (comportement "flash").
 */
function flash_get(string $type): ?string {
    return Flash::get($type);
}

/* ======================
 *  Helpers ENV
 * ====================== */

/**
 * Récupère une variable d'environnement en utilisant env() si disponible,
 * sinon getenv(). Retourne $default si non définie.
 *
 * @param string $key     Nom de la variable d'environnement
 * @param mixed  $default Valeur de secours si la variable est absente
 *
 * Permet d'abstraire la source des paramètres (fichier .env, variables système, etc.)
 * et d'éviter les notices en cas de clé manquante.
 */
function app_env(string $key, $default = null) {
  // Si une fonction globale env() existe (type Laravel / Symfony Dotenv),
  // on l'utilise en priorité pour rester cohérent avec l'écosystème.
  if (function_exists('env')) {
    $v = env($key, null);
    return $v === null ? $default : $v;
  }

  // Fallback sur getenv() si aucune fonction env() n'est disponible
  $v = getenv($key);
  return ($v === false || $v === null) ? $default : $v;
}

/**
 * Email de contact utilisé pour les appels à Nominatim (politique OSM).
 * Ordre de priorité :
 *  - NOMINATIM_EMAIL
 *  - GMAIL_USERNAME
 *  - adresse de secours générique
 *
 * Cet email est envoyé côté User-Agent pour respecter les conditions d'utilisation
 * de Nominatim et permettre aux mainteneurs OSM de contacter l'émetteur en cas d'abus.
 */
function nominatim_email(): string {
  // 1) Email spécifique pour Nominatim, si défini
  $mail = (string)app_env('NOMINATIM_EMAIL', '');
  if ($mail !== '') {
    return $mail;
  }

  // 2) Sinon, on réutilise le compte GMail générique du projet
  $mail = (string)app_env('GMAIL_USERNAME', '');
  if ($mail !== '') {
    return $mail;
  }

  // 3) Fallback statique : évite d'envoyer des requêtes sans contact
  return 'noreply.carte.interactive@gmail.com';
}

/* ======================
 *  Assets front (Leaflet, etc.)
 * ====================== */

if (!function_exists('ensure_public_vendor_asset')) {
    /**
     * Garantit que les assets front (Leaflet, MarkerCluster, …) sont disponibles sous public/vendor.
     * Copie récursivement depuis vendor/$subdir si besoin.
     *
     * @param string $subdir Sous-dossier attendu (ex: 'leaflet' ou 'leaflet-markercluster').
     * @return bool true si les fichiers sont disponibles (copiés ou déjà là), false sinon.
     */
    function ensure_public_vendor_asset(string $subdir): bool {
        static $cache = [];
        if (isset($cache[$subdir])) {
            return $cache[$subdir];
        }

        $projectRoot = \dirname(__DIR__);
        $source      = $projectRoot . '/vendor/' . \ltrim($subdir, '/\\');
        $targetBase  = $projectRoot . '/public/vendor';
        $target      = $targetBase . '/' . \ltrim($subdir, '/\\');

        if (\is_dir($target)) {
            return $cache[$subdir] = true;
        }

        if (!\is_dir($source)) {
            return $cache[$subdir] = false;
        }

        if (!\is_dir($targetBase) && !@\mkdir($targetBase, 0775, true) && !\is_dir($targetBase)) {
            return $cache[$subdir] = false;
        }

        $ok = copy_dir_recursive($source, $target);
        return $cache[$subdir] = $ok;
    }
}

if (!function_exists('copy_dir_recursive')) {
    /**
     * Copie récursivement un répertoire (utilisé pour dupliquer les assets front en public/vendor).
     */
    function copy_dir_recursive(string $source, string $dest): bool {
        if (!\is_dir($source)) {
            return false;
        }

        if (!@\mkdir($dest, 0775, true) && !\is_dir($dest)) {
            return false;
        }

        $items = \scandir($source);
        if ($items === false) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $source . DIRECTORY_SEPARATOR . $item;
            $to   = $dest . DIRECTORY_SEPARATOR . $item;

            if (\is_dir($from)) {
                if (!copy_dir_recursive($from, $to)) {
                    return false;
                }
            } else {
                if (!\copy($from, $to)) {
                    return false;
                }
            }
        }

        return true;
    }
}

/* ======================
 *  Normalisations
 * ====================== */

/**
 * Normalise un code postal français : conserve uniquement les chiffres (max 5).
 *
 * @param string $cp Code postal brut saisi par l'utilisateur ou provenant d'une source externe
 * @return string Code postal nettoyé sur 5 caractères max (peut être plus court si incomplet)
 *
 * Objectif : homogénéiser les données avant sauvegarde ou géocodage.
 */
function normalize_cp(string $cp): string {
  // Supprime tous les caractères non numériques
  $cp = preg_replace('/\D+/', '', $cp);

  // Tronque proprement à 5 chiffres (format standard FR)
  return substr($cp, 0, 5);
}

/**
 * Normalise grossièrement un libellé de rue français
 * (expansion de sigles courants, nettoyage des espaces).
 *
 * @param string $s Adresse brute (souvent issue d'une saisie utilisateur)
 * @return string Adresse plus homogène pour le stockage ou le géocodage
 *
 * Attention : cette fonction ne vise pas l'exhaustivité mais
 * une normalisation "soft" pour améliorer le taux de match côté Nominatim.
 */
function normalize_french_street(string $s): string {
  // Trim initial pour éviter les espaces parasites au début/fin
  $s = trim($s);
  if ($s === '') return $s;

  // Quelques abréviations fréquentes en FR → libellés complets
  // Les regex sont insensibles à la casse et gèrent les éventuels points (ex: "av.", "bd.")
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

  // Application séquentielle des règles de substitution
  foreach ($patterns as $re => $to) {
    $res = preg_replace($re, $to, $s);
    if ($res !== null) {
      $s = $res;
    }
  }

  // Normalise les espaces multiples (un seul espace entre les mots)
  $res = preg_replace('/\s{2,}/u', ' ', $s);
  return $res !== null ? $res : $s;
}

/* ======================
 *  HTTP JSON / cURL
 * ====================== */

/**
 * Effectue un appel HTTP GET JSON via cURL.
 *
 * Contraintes :
 *  - n'accepte que les URLs HTTPS valides
 *  - vérifie le certificat TLS
 *  - applique un léger throttle (~1 requête/s) pour Nominatim
 *
 * Retourne un tableau associatif décodé ou null en cas d'erreur.
 *
 * Cette fonction est volontairement générique mais sécurisée :
 * - on force HTTPS pour éviter les fuites en clair
 * - on désactive le follow-location pour garder le contrôle des redirections
 * - on impose IPv4 pour limiter certains soucis réseau (DNS / IPv6 partiels)
 */
function curl_json(string $url): ?array {
  // Rejette les URLs non valides ou non HTTPS
  if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $url)) {
    return null;
  }

  // User-Agent explicite avec contact, demandé par OSM/Nominatim
  $ua = 'CarteInteractive/1.0 (+contact: ' . nominatim_email() . ')';

  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,   // On récupère la réponse sous forme de chaîne
    CURLOPT_CONNECTTIMEOUT => 8,      // Timeout de connexion raisonnable
    CURLOPT_TIMEOUT        => 8,      // Timeout global de la requête
    CURLOPT_HTTPHEADER     => [
      'Accept: application/json',
      'Accept-Language: fr-FR,fr;q=0.9',
    ],
    CURLOPT_USERAGENT      => $ua,
    CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4, // Forcer IPv4 pour plus de compatibilité
    CURLOPT_FOLLOWLOCATION => false,             // Pas de redirection automatique
    CURLOPT_SSL_VERIFYPEER => true,              // Vérification du certificat serveur
    CURLOPT_SSL_VERIFYHOST => 2,                 // Vérification stricte du nom d'hôte
  ]);

  // Respecte le rythme recommandé par Nominatim (~1 requête/seconde)
  // On ajoute une marge de sécurité (1,1 s) pour éviter de saturer l'API
  usleep(1_100_000);

  $resp = curl_exec($ch);
  $err  = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  // Si cURL remonte une erreur, si le code HTTP n'est pas 200
  // ou si la réponse est vide, on considère que l'appel a échoué.
  if ($err || $code !== 200 || !$resp) {
    return null;
  }

  // Tentative de décodage JSON ; si ce n'est pas un tableau, on renvoie null
  $data = json_decode($resp, true);
  return is_array($data) ? $data : null;
}

/* ======================
 *  Géocodage Nominatim
 * ====================== */

/**
 * Géocodage structuré via Nominatim (rue / ville / CP / pays).
 *
 * @param string $street  Libellé de rue (idéalement déjà normalisé)
 * @param string $city    Ville/commune
 * @param string $postal  Code postal
 * @param string $country Pays, "France" par défaut
 *
 * @return array|null ['lat'=>float,'lng'=>float,'display_name'=>string] ou null si échec
 *
 * Utilisation recommandée lorsque l'on dispose d'éléments d'adresse séparés et fiables.
 */
function geocode_structured(string $street, string $city, string $postal, string $country = 'France'): ?array {
  $base = 'https://nominatim.openstreetmap.org/search';

  // Construction de la query string dans le format attendu par Nominatim
  $qs = http_build_query([
    'format'         => 'jsonv2',
    'limit'          => 1,
    'addressdetails' => 1,
    'country'        => $country,
    'countrycodes'   => 'fr',
    'street'         => $street,
    'city'           => $city,
    'postalcode'     => $postal,
    'email'          => nominatim_email(),
  ], '', '&', PHP_QUERY_RFC3986);

  // Appel HTTP sécurisé via le helper cURL générique
  $d = curl_json($base . '?' . $qs);
  if (!is_array($d) || empty($d[0]['lat']) || empty($d[0]['lon'])) {
    // Aucun résultat exploitable : soit pas de match, soit réponse invalide
    return null;
  }

  // On renvoie un tableau simplifié, avec lat/lng arrondis pour limiter le bruit
  return [
    'lat'          => round((float)$d[0]['lat'], 8),
    'lng'          => round((float)$d[0]['lon'], 8),
    'display_name' => $d[0]['display_name'] ?? '',
  ];
}

/**
 * Géocodage libre (adresse complète en une seule chaîne).
 *
 * @param string $q Adresse complète (rue + CP + ville + pays, etc.)
 *
 * @return array|null ['lat'=>float,'lng'=>float,'display_name'=>string] ou null si échec
 *
 * Utile lorsque l'on dispose d'une adresse déjà concaténée ou que les données
 * sont peu structurées. Le résultat peut être moins précis qu'en mode structuré.
 */
function geocode_free(string $q): ?array {
  $base = 'https://nominatim.openstreetmap.org/search';

  // On laisse Nominatim parser la chaîne libre (q)
  $qs = http_build_query([
    'format' => 'jsonv2',
    'limit'  => 1,
    'q'      => $q,
    'email'  => nominatim_email(),
  ], '', '&', PHP_QUERY_RFC3986);

  $d = curl_json($base . '?' . $qs);
  if (!is_array($d) || empty($d[0]['lat']) || empty($d[0]['lon'])) {
    return null;
  }

  return [
    'lat'          => round((float)$d[0]['lat'], 8),
    'lng'          => round((float)$d[0]['lon'], 8),
    'display_name' => $d[0]['display_name'] ?? '',
  ];
}
