<?php
// Vue fiche maison mère
declare(strict_types=1);

$base = $base ?? '';
$parentName = (string)($parent['parent_name'] ?? 'Maison mère');
$address = trim((string)($parent['address'] ?? ''));
$city = trim((string)($parent['city'] ?? ''));
$postal = trim((string)($parent['postal_code'] ?? ''));
$nonce  = function_exists('csp_nonce') ? csp_nonce() : '';

ensure_public_vendor_asset('leaflet');
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($parentName) ?> • Maison mère</title>
  <?php if ($lat !== null && $lng !== null): ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/vendor/leaflet/leaflet.css">
    <script src="<?= htmlspecialchars($base) ?>/vendor/leaflet/leaflet.js"></script>
  <?php endif; ?>
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/company.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body class="company-page">
  <?php include dirname(__DIR__, 2) . '/includes/header.php'; ?>

  <main class="company-main" id="top">
    <div class="company-card">
      <h2 class="company-title"><?= htmlspecialchars($parentName) ?></h2>

      <div class="company-row">
        <strong>Adresse :</strong><br>
        <?= $address !== '' ? htmlspecialchars($address) : '—' ?><br>
        <?= $postal !== '' || $city !== '' ? htmlspecialchars(trim($postal . ' ' . $city)) : '' ?>
      </div>

      <div class="company-row">
        <strong>Téléphone :</strong><br>
        <?php if (!empty($parent['phone'])): ?>
          <a href="tel:<?= htmlspecialchars($parent['phone']) ?>"><?= htmlspecialchars($parent['phone']) ?></a>
        <?php else: ?>
          —
        <?php endif; ?>
      </div>

      <div class="company-row">
        <strong>Email :</strong><br>
        <?php if (!empty($parent['email'])): ?>
          <a href="mailto:<?= htmlspecialchars($parent['email']) ?>"><?= htmlspecialchars($parent['email']) ?></a>
        <?php else: ?>
          —
        <?php endif; ?>
      </div>

      <div class="company-row">
        <strong>Site :</strong><br>
        <?php if (!empty($websiteUrl)): ?>
          <a class="company-url" target="_blank" rel="noopener" href="<?= htmlspecialchars($websiteUrl) ?>">
            <?= htmlspecialchars($websiteLabel ?? $websiteUrl) ?>
          </a>
        <?php else: ?>
          —
        <?php endif; ?>
      </div>

      <div class="company-row">
        <strong>Notes :</strong><br>
        <span class="muted">
          <?php if (!empty($parent['notes'])): ?>
            <?= nl2br(htmlspecialchars($parent['notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?>
          <?php else: ?>
            —
          <?php endif; ?>
        </span>
      </div>

      <div class="company-row"><strong>Entreprises liées :</strong></div>
      <?php if (!empty($companies)): ?>
        <ul class="company-contacts">
          <?php foreach ($companies as $c): ?>
            <li>
              <?= htmlspecialchars($c['c_name']) ?>
              <?php if (!empty($c['c_city'])): ?>
                — <?= htmlspecialchars($c['c_city']) ?>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="muted">—</p>
      <?php endif; ?>

      <div class="company-actions">
        <?php if ($gmapsUrl): ?>
          <a class="btn secondary" target="_blank" rel="noopener" href="<?= htmlspecialchars($gmapsUrl) ?>">Itinéraire</a>
        <?php endif; ?>
      </div>

      <?php if ($lat !== null && $lng !== null): ?>
        <div
          id="company-map"
          data-lat="<?= htmlspecialchars((string)$lat) ?>"
          data-lng="<?= htmlspecialchars((string)$lng) ?>"
          data-title="<?= htmlspecialchars($parentName) ?>"
          data-address="<?= htmlspecialchars($fullAddress) ?>"
        ></div>
      <?php else: ?>
        <p class="company-no-geo muted">Coordonnées géographiques indisponibles.</p>
      <?php endif; ?>
    </div>
  </main>

  <?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>

  <?php if ($lat !== null && $lng !== null): ?>
  <script nonce="<?= htmlspecialchars($nonce) ?>">
    document.addEventListener('DOMContentLoaded', function(){
      var mapEl = document.getElementById('company-map');
      if (!mapEl || typeof L === 'undefined') return;
      var lat = parseFloat(mapEl.dataset.lat);
      var lng = parseFloat(mapEl.dataset.lng);
      var title = mapEl.dataset.title || '';
      var addr = mapEl.dataset.address || '';
      var map = L.map('company-map').setView([lat, lng], 14);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap'
      }).addTo(map);
      L.marker([lat, lng]).addTo(map).bindPopup('<strong>'+title+'</strong><br>'+addr);
    });
  </script>
  <?php endif; ?>
</body>
</html>
