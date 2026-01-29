<?php
// site_carte_interactive_refacto/includes/footer.php
declare(strict_types=1);

// Base URL commune, utilisable depuis /public et /public/admin
// On part du répertoire du script exécuté (index.php ou admin/index.php)
// puis on enlève éventuellement le suffixe /admin pour retomber sur /public.
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base      = preg_replace('#/admin$#', '', $scriptDir); // "" ou "/site_carte_interactive_refacto/public"

// Paramètres d’identification et de contact
// Ces valeurs peuvent être externalisées plus tard dans une config ou un .env
// si le projet doit être déployé sur plusieurs environnements.
$companyName   = "M'Road Experiences";
$brandTagline  = "Les experts du marketing opérationnel retail et centres commerciaux.";
$contactAddr   = "30 Av. Henri Malacrida Bâtiment D, 13100 Aix-en-Provence";
$contactPhone  = "04 84 49 25 10";
$contactEmail  = "paul.capobianco13@gmail.com";

// Chemins des logos (système de fichiers + URLs publiques)
// On distingue ici :
//  - les chemins sur le disque (Fs = FileSystem)
//  - les URLs accessibles depuis le navigateur (Url)
$root      = dirname(__DIR__);          // .../site_carte_interactive_refacto
$publicDir = $root . '/public';         // .../site_carte_interactive_refacto/public

$logoWebpFs = $publicDir . '/img/logo-mroad.webp';
$logoPngFs  = $publicDir . '/img/logo.png';

$hasWebp = is_file($logoWebpFs);
$hasPng  = is_file($logoPngFs);

$logoWebpUrl = $base . '/img/logo-mroad.webp';
$logoPngUrl  = $base . '/img/logo.png';

/**
 * Construit un lien tel: normalisé à partir d’un numéro français.
 *
 * Exemple : "04 84 49 25 10" → "tel:+33484492510"
 *
 * On supprime tous les caractères non numériques, puis on remplace le
 * 0 initial par l’indicatif pays 33. La chaîne retournée est prête à
 * être utilisée dans un href="tel:...".
 */
if (!function_exists('tel_href')) {
    function tel_href(string $phone): string {
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits && $digits[0] === '0') {
            $digits = '33' . substr($digits, 1);
        }
        return 'tel:+' . $digits;
    }
}
?>
<footer class="ci-footer">
  <div class="ci-footer__grid">

    <!-- Colonne 1 : identité / marque
         Affiche le logo si présent (WebP ou PNG), sinon le nom de la société.
         Permet de garder un fallback propre en cas d'asset manquant. -->
    <div class="ci-footer__brand">
      <?php if ($hasWebp || $hasPng): ?>
        <picture class="ci-footer__logo">
          <?php if ($hasWebp): ?>
            <source srcset="<?= htmlspecialchars($logoWebpUrl) ?>" type="image/webp">
          <?php endif; ?>
          <img class="ci-footer__logoimg"
               src="<?= htmlspecialchars($hasPng ? $logoPngUrl : $logoWebpUrl) ?>"
               alt="M'Road Experiences"
               width="280" height="126"
               decoding="async" loading="lazy">
        </picture>
      <?php else: ?>
        <strong class="ci-footer__brandname"><?= htmlspecialchars($companyName) ?></strong>
      <?php endif; ?>

      <div>
        <p class="ci-footer__brandname"><?= htmlspecialchars($companyName) ?></p>
        <p class="ci-footer__tagline"><?= htmlspecialchars($brandTagline) ?></p>
      </div>
    </div>

    <!-- Colonne 2 : liens réglementaires
         Liens vers les pages légales et un bouton pour ouvrir la modale
         de gestion des préférences cookies. -->
    <div class="ci-footer__block">
      <h3 class="ci-footer__title">Liens utiles</h3>
      <ul class="ci-footer__links">
        <li>
          <a href="<?= htmlspecialchars($base) ?>/index.php?route=/legal-notice">
            Mentions légales
          </a>
        </li>
        <li>
          <a href="<?= htmlspecialchars($base) ?>/index.php?route=/privacy-policy">
            Politique de confidentialité
          </a>
        </li>
        <li>
          <button type="button" class="ci-footer__linklike" id="cookie-preferences">
            Préférences cookies
          </button>
        </li>
      </ul>
    </div>

    <!-- Colonne 3 : coordonnées
         Bloc <address> sémantique avec icônes inline SVG pour l’accessibilité.
         Les liens téléphone et e-mail sont cliquables sur mobile et desktop. -->
    <div class="ci-footer__block">
      <h3 class="ci-footer__title">Informations contact</h3>
      <address class="ci-footer__contact">
        <p>
          <svg class="ci-icon" viewBox="0 0 24 24" aria-hidden="true"
               xmlns="http://www.w3.org/2000/svg">
            <path
              d="M12 2a7 7 0 0 1 7 7c0 5-7 12-7 12S5 14 5 9a7 7 0 0 1 7-7zm0 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"
              fill="currentColor"
            />
          </svg>
          <span class="ci-addr"><?= htmlspecialchars($contactAddr) ?></span>
        </p>
        <p>
          <svg class="ci-icon" viewBox="0 0 24 24" aria-hidden="true"
               xmlns="http://www.w3.org/2000/svg">
            <path
              d="M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25c1.2.38 2.3.57 3.6.57a1 1 0 0 1 1 1v3.6a1 1 0 0 1-1 1A17 17 0 0 1 3 5a1 1 0 0 1 1-1h3.6a1 1 0 0 1 1 1c0 1.3.19 2.4.57 3.6a1 1 0 0 1-.25 1L6.6 10.8z"
              fill="currentColor"
            />
          </svg>
          <a class="ci-contact-link" href="<?= htmlspecialchars(tel_href($contactPhone)) ?>">
            <?= htmlspecialchars($contactPhone) ?>
          </a>
        </p>
        <p>
          <svg class="ci-icon" viewBox="0 0 24 24" aria-hidden="true"
               xmlns="http://www.w3.org/2000/svg">
            <path
              d="M4 6h16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2zm0 0 8 6 8-6"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
            />
          </svg>
          <a class="ci-contact-link" href="mailto:<?= htmlspecialchars($contactEmail) ?>">
            <?= htmlspecialchars($contactEmail) ?>
          </a>
        </p>
      </address>
    </div>

  </div>

  <div class="ci-footer__bottom">
    <small>© <?= date('Y') ?> <?= htmlspecialchars($companyName) ?> — Tous droits réservés</small>
  </div>

  <!-- Fenêtre modale : information sur les cookies essentiels
       Utilise <dialog> pour proposer une petite fenêtre de réglages,
       même si ici seuls les cookies essentiels sont autorisés. -->
  <dialog id="cookie-modal" aria-labelledby="cookie-title" class="ci-cookiemodal">
    <form method="dialog">
      <div class="ci-cookiemodal__header">
        <h2 id="cookie-title">Préférences cookies</h2>
      </div>
      <div class="ci-cookiemodal__body">
        <p>Seuls les cookies <strong>essentiels</strong> de sécurité et de session sont utilisés sur ce site interne.</p>
        <fieldset class="ci-cookiemodal__group">
          <label class="ci-switch">
            <input type="checkbox" checked disabled>
            <span>Essentiels (sécurité, session)</span>
          </label>
        </fieldset>
        <p class="ci-cookiemodal__hint">
          Voir la
          <a href="<?= htmlspecialchars($base) ?>/index.php?route=/privacy-policy">
            Politique de confidentialité
          </a>.
        </p>
      </div>
      <div class="ci-cookiemodal__footer">
        <button class="ci-btn ci-btn--primary" type="submit">Fermer</button>
      </div>
    </form>
  </dialog>
</footer>

<!-- JS global de l’interface (header, cookies, pages, etc.)
     Chargé en module ES. Le nonce CSP est injecté pour autoriser ce script
     même avec une politique CSP stricte (pas de 'unsafe-inline'). -->
<?php $assetVersion = '1.0.1'; ?>
<script
  type="module"
  src="<?= htmlspecialchars($base) ?>/js/main.js?v=<?= htmlspecialchars($assetVersion) ?>"
  nonce="<?= htmlspecialchars(function_exists('csp_nonce') ? csp_nonce() : '') ?>"
></script>
