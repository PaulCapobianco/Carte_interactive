<?php
// site_carte_interactive_refacto/src/Views/Company.php
declare(strict_types=1);

/**
 * Vue "Fiche entreprise".
 *
 * Variables fournies par le contrôleur :
 * @var array       $company       Données brutes de l’entreprise (table companies + typology)
 * @var array       $contacts      Liste des contacts liés à l’entreprise
 * @var float|null  $lat           Latitude éventuelle pour l’affichage de la carte
 * @var float|null  $lng           Longitude éventuelle pour l’affichage de la carte
 * @var string      $gmapsUrl      URL d’itinéraire Google Maps
 * @var string|null $websiteUrl    URL normalisée du site web (ou null)
 * @var string|null $websiteLabel  Libellé "humain" pour le lien du site (ou null)
 * @var string      $fullAddress   Adresse complète textuelle (fallback pour l’itinéraire)
 */

ensure_public_vendor_asset('leaflet');

// Déduction de la base pour les assets à partir de SCRIPT_NAME (même logique que dans le header)
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$needle = '/public/';
$pos    = strpos($script, $needle);
$base   = ($pos !== false)
    // Cas d’un front-controller index.php situé sous /public : on récupère le segment jusqu’à /public
    ? substr($script, 0, $pos + strlen('/public')) // ex. "/site_carte_interactive_refacto/public"
    // Cas où le vhost pointe déjà directement sur /public : $base reste vide et les chemins sont relatifs
    : '';                                          // cas où le docroot pointe déjà sur /public
// Préparation de libellés sécurisés côté PHP
$companyName    = (string)($company['c_name'] ?? 'Entreprise');
$rawTypology    = trim((string)($company['typology'] ?? ''));
$typologyLabel  = $rawTypology !== '' ? $rawTypology : 'Typologie non renseignée';
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title><?= htmlspecialchars($companyName) ?> • Fiche entreprise</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <?php if ($lat !== null && $lng !== null): ?>
    
    
    <link rel="stylesheet"
          href="<?= htmlspecialchars($base) ?>/vendor/leaflet/leaflet.css">
    <script src="<?= htmlspecialchars($base) ?>/vendor/leaflet/leaflet.js"></script>
  <?php endif; ?>

  
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/company.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body class="company-page">
  <?php include dirname(__DIR__, 2) . '/includes/header.php'; ?>

  <main class="company-main">
    <div class="company-card">
      
      <h2 class="company-title"><?= htmlspecialchars($companyName) ?></h2>
      <div class="company-parent muted"><strong>Typologie :</strong> <?= htmlspecialchars($typologyLabel) ?></div>
      <?php if (!empty($company['parent_name'])): ?>
        <?php $parentId = isset($company['parent_id']) ? (int)$company['parent_id'] : null; ?>
        <div class="company-parent muted">
          <strong>Maison mère :</strong>
          <?php if ($parentId > 0): ?>
            <a href="<?= htmlspecialchars($base) ?>/index.php?route=/parent-company&id=<?= $parentId ?>">
              <?= htmlspecialchars($company['parent_name']) ?>
            </a>
          <?php else: ?>
            <?= htmlspecialchars($company['parent_name']) ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      
      <div class="company-row">
        <strong>Adresse :</strong><br>
        <?php
          $addr1 = trim((string)($company['c_adress'] ?? ''));
          $addr2 = trim(trim((string)($company['c_postal_code'] ?? '')) . ' ' . trim((string)($company['c_city'] ?? '')));
          echo $addr1 !== '' ? htmlspecialchars($addr1) : '—';
          echo '<br>';
          if ($addr2 !== '') {
              echo htmlspecialchars($addr2);
          }
        ?>
      </div>

      
      <div class="company-row">
        <strong>Téléphone :</strong><br>
        <?php if (!empty($company['c_phone'])): ?>
          <a href="tel:<?= htmlspecialchars($company['c_phone']) ?>">
            <?= htmlspecialchars($company['c_phone']) ?>
          </a>
        <?php else: ?>
          —
        <?php endif; ?>
      </div>

      <div class="company-row">
        <strong>Email :</strong><br>
        <?php if (!empty($company['c_email'])): ?>
          <a href="mailto:<?= htmlspecialchars($company['c_email']) ?>">
            <?= htmlspecialchars($company['c_email']) ?>
          </a>
        <?php else: ?>
          —
        <?php endif; ?>
      </div>

      
      <div class="company-row">
        <strong>Site :</strong><br>
        <?php if ($websiteUrl): ?>
          <a class="company-url"
             target="_blank"
             rel="noopener"
             href="<?= htmlspecialchars($websiteUrl) ?>"
             title="<?= htmlspecialchars($websiteUrl) ?>">
            <?= htmlspecialchars($websiteLabel ?? $websiteUrl) ?>
          </a>
        <?php else: ?>
          —
        <?php endif; ?>
      </div>


      
      <div class="company-row">
        <strong>Commercial :</strong><br>
        <?php $commercials = $company['c_commercials'] ?? null; ?>
        <?= $commercials !== null && $commercials !== '' ? htmlspecialchars((string)$commercials) : '—' ?>
      </div>

      <div class="company-row">
        <strong>Taux de reversement (%):</strong><br>
        <?php $reverse = $company['c_reverse_rate'] ?? null; ?>
        <?= $reverse !== null && $reverse !== '' ? htmlspecialchars((string)$reverse) : '—' ?>
      </div>

      <div class="company-row">
        <strong>Centre en gestion :</strong><br>
        <?php
          $managed = $company['c_is_managed'] ?? null;
          if ($managed === null || $managed === '') {
              echo '—';
          } else {
              echo ((int)$managed === 1) ? 'Oui' : 'Non';
          }
        ?>
      </div>

      <div class="company-row">
        <strong>Nombre d’emplacements :</strong><br>
        <?php $spots = $company['c_nb_spots'] ?? null; ?>
        <?= $spots !== null && $spots !== '' ? htmlspecialchars((string)$spots) : '—' ?>
      </div>

      
      <div class="company-row">
        <strong>Notes :</strong><br>
        <span class="muted">
          <?php if (!empty($company['c_notes'])): ?>
            <?= nl2br(htmlspecialchars($company['c_notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?>
          <?php else: ?>
            —
          <?php endif; ?>
        </span>
      </div>

      
      <div class="company-row"><strong>Contacts :</strong></div>
      <?php if (!empty($contacts)): ?>
        <ul class="company-contacts">
          <?php foreach ($contacts as $ct): ?>
            <li>
              <?= htmlspecialchars($ct['co_full_name']) ?>
              <?php if (!empty($ct['co_phone'])): ?>
                — 📞 <?= htmlspecialchars($ct['co_phone']) ?>
              <?php endif; ?>
              <?php if (!empty($ct['co_email'])): ?>
                — ✉️ <a href="mailto:<?= htmlspecialchars($ct['co_email']) ?>">
                  <?= htmlspecialchars($ct['co_email']) ?>
                </a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="muted">—</p>
      <?php endif; ?>
      
      <div class="company-actions">
        <a class="btn secondary"
           target="_blank"
           rel="noopener"
           href="<?= htmlspecialchars($gmapsUrl) ?>">
          Itinéraire
        </a>
      </div>

      <?php if ($lat !== null && $lng !== null): ?>
        
        <div
          id="company-map"
          data-lat="<?= htmlspecialchars((string)$lat) ?>"
          data-lng="<?= htmlspecialchars((string)$lng) ?>"
          data-title="<?= htmlspecialchars($companyName) ?>"
          data-address="<?= htmlspecialchars($company['c_adress'] . ' • ' . $company['c_postal_code'] . ' ' . $company['c_city']) ?>"
        ></div>
      <?php else: ?>
        
        <p class="company-no-geo muted">
          Coordonnées géographiques indisponibles pour cette entreprise.
        </p>
      <?php endif; ?>
    </div>
  </main>

  <?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
</body>
</html>
