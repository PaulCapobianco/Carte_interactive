<?php
// site_carte_interactive_refacto/src/Views/Home.php
declare(strict_types=1);

/**
 * Vue "Accueil" avec carte Leaflet + liste des dernières entreprises.
 */

$nonce = function_exists('csp_nonce') ? csp_nonce() : '';
ensure_public_vendor_asset('leaflet');
ensure_public_vendor_asset('leaflet-markercluster');

/* ------- Variables layout ------- */
$title       = 'Accueil';
$bodyClass   = 'page-home';
$styles      = ['home.css'];
$heroTitle   = "Carte interactive M’Road";
$heroImage   = 'fond2.webp';
$heroVariant = 'dark';
$noHero      = false;

/**
 * IMPORTANT : on remet Leaflet dans le head via $headExtra,
 * sinon la carte ne peut pas se charger.
 */
$headExtra = '
<link rel="stylesheet" href="'.htmlspecialchars($base).'/vendor/leaflet/leaflet.css">
<link rel="stylesheet" href="'.htmlspecialchars($base).'/vendor/leaflet-markercluster/MarkerCluster.css">
<link rel="stylesheet" href="'.htmlspecialchars($base).'/vendor/leaflet-markercluster/MarkerCluster.Default.css">
<script src="'.htmlspecialchars($base).'/vendor/leaflet/leaflet.js"></script>
<script src="'.htmlspecialchars($base).'/vendor/leaflet-markercluster/leaflet.markercluster.js"></script>
';

/* ------- Contenu page ------- */
ob_start();
?>
<main class="main-home">
  <div class="card home-card">
    <section class="mapwrap" id="map-section">
      <form method="get" action="<?= htmlspecialchars($base) ?>/index.php" class="toolbar filters">
        <input type="hidden" name="route" value="/home">
        <strong>Filtrer la carte :</strong>

        <label>Typologie
          <select id="filterTypology" name="typology" class="select" onchange="this.form.submit()">
            <option value="">— TOUTES —</option>
            <?php foreach ($typologies as $s):
              $sid = (string)(int)$s['typo_id'];
              $selected = ($filter_typology !== '' &&
                ((string)$filter_typology === $sid || $filter_typology === (string)$s['typo_name']))
                ? 'selected' : '';
            ?>
              <option value="<?= htmlspecialchars($sid) ?>" <?= $selected ?>>
                <?= htmlspecialchars($s['typo_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label>Maison mère
          <select id="filterParent" name="parent" class="select" onchange="this.form.submit()">
            <option value="">— TOUTES —</option>
            <option value="none" <?= $filter_parent === 'none' ? 'selected' : '' ?>>Sans maison mère</option>
            <?php foreach ($parentCompanies as $pc): ?>
              <option value="<?= (int)$pc['parent_id'] ?>"
                <?= ($filter_parent !== '' && (string)$filter_parent === (string)(int)$pc['parent_id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($pc['parent_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label>Département
          <select id="filterDept" name="dept" class="select" onchange="this.form.submit()">
            <option value="">— TOUS —</option>
            <?php foreach ($deptOptions as $opt): ?>
              <option value="<?= htmlspecialchars($opt['code']) ?>"
                <?= ($filter_dept!=='' && strtoupper($filter_dept)===strtoupper($opt['code']))?'selected':'' ?>>
                <?= htmlspecialchars($opt['label']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label>Ville
          <select id="filterCity" name="city" class="select" onchange="this.form.submit()">
            <option value="">— TOUTES —</option>
            <?php foreach ($cities as $ci): ?>
              <option value="<?= htmlspecialchars($ci) ?>"
                <?= ($filter_city!=='' && strtoupper($filter_city)===strtoupper($ci))?'selected':'' ?>>
                <?= htmlspecialchars($ci) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label>Recherche
          <input
            id="q"
            name="q"
            type="search"
            value="<?= htmlspecialchars($search_q) ?>"
            class="input"
            placeholder="Nom, ville, typologie, maison mère, contact…"
          >
        </label>

        <div class="toolbar-actions">
          <button class="btn" type="submit">Appliquer</button>
          <a id="resetBtn" class="btn secondary" href="<?= htmlspecialchars($base) ?>/index.php?route=/home">Réinitialiser</a>
        </div>
      </form>

      <div id="map"></div>
    </section>

    <section class="home-latest">
      <div class="card home-latest-card">
        <h2 class="home-latest__title">Dernières entreprises ajoutées</h2>

        <?php if (!$recent): ?>
          <p class="muted home-latest__empty">Aucune entreprise pour le moment.</p>
        <?php else: ?>
          <div class="home-latest__table-wrap">
            <table class="recent-table">
              <thead>
              <tr>
                <th scope="col">Nom</th>
                <th scope="col">Ville</th>
                <th scope="col">Typologie</th>
                <th scope="col">Voir</th>
              </tr>
              </thead>
              <tbody>
              <?php foreach ($recent as $c): ?>
                <tr>
                  <td data-label="Nom">
                    <a
                      class="recent-table__name-link"
                      href="<?= htmlspecialchars($base) ?>/index.php?route=/company&id=<?= (int)$c['c_id'] ?>"
                      title="Ouvrir la fiche de <?= htmlspecialchars($c['c_name']) ?>"
                    >
                      <?= htmlspecialchars($c['c_name']) ?>
                    </a>
                  </td>
                  <td data-label="Ville" style="text-transform:uppercase;">
                    <?= htmlspecialchars($c['c_postal_code'].' '.$c['c_city']) ?>
                  </td>
                  <td data-label="Typologie" style="text-transform:uppercase;">
                    <?= htmlspecialchars($c['typology_name']) ?>
                  </td>
                  <td data-label="Voir">
                    <div class="actions">
                      <a class="btn ghost small"
                         href="<?= htmlspecialchars($base) ?>/index.php?route=/home&c_id=<?= (int)$c['c_id'] ?>#map-section"
                         title="Voir sur la carte">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                          <path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5Z"/>
                        </svg>
                        <span>Voir sur la carte</span>
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>
</main>

<script nonce="<?= htmlspecialchars($nonce) ?>">
  window.HOME_DATA = <?= json_encode(
    ['companies' => $companies, 'focusId' => $focusId],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
  ) ?>;
</script>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 2) . '/includes/layout.php';
