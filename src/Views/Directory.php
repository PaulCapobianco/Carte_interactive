<?php
// site_carte_interactive_refacto/src/Views/Directory.php
declare(strict_types=1);

/**
 * Vue « Annuaire » : listing paginé des entreprises avec filtres.
 * La vue reste entièrement rendue côté serveur (fallback), mais expose
 * certains points d’ancrage (#dir-tbody, #dir-pagination, #dir-resetBtn)
 * pour que le module JavaScript puisse rafraîchir partiellement la table.
 */

$title = 'Annuaire des entreprises';
$styles = ['admin-pagination.css', 'directory.css'];
$bodyClass = 'page-directory';

ob_start();
?>
<main class="page">
  <div class="card directory-filter-card">
    <form method="get"
        action="<?= htmlspecialchars($base) ?>/index.php"
        class="toolbar filters"
        id="dir-filters">
    <input type="hidden" name="route" value="/directory">

    <label>Typologie
      <select name="typology" class="select" style="min-width:220px" onchange="this.form.submit()">
        <option value="">— TOUTES —</option>
        <?php foreach ($typologies as $s): ?>
          <option value="<?= (int)$s['typo_id'] ?>"
            <?= ($filterTypology !== '' && (string)$filterTypology === (string)(int)$s['typo_id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($s['typo_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>Maison mère
      <select name="parent" class="select" style="min-width:220px" onchange="this.form.submit()">
        <option value="">— TOUTES —</option>
        <option value="none" <?= $filterParent === 'none' ? 'selected' : '' ?>>Sans maison mère</option>
        <?php foreach ($parentCompanies as $pc): ?>
          <option value="<?= (int)$pc['parent_id'] ?>"
            <?= ($filterParent !== '' && (string)$filterParent === (string)(int)$pc['parent_id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($pc['parent_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>Département
      <select name="dept" class="select" style="min-width:220px" onchange="this.form.submit()">
        <option value="">— TOUS —</option>
        <?php foreach ($deptOptions as $opt): ?>
          <option value="<?= htmlspecialchars($opt['code']) ?>"
            <?= ($filterDept !== '' && strtoupper($filterDept) === strtoupper($opt['code'])) ? 'selected' : '' ?>>
            <?= htmlspecialchars($opt['label']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>Ville
      <select name="city" class="select" style="min-width:220px" onchange="this.form.submit()" id="dir-city">
        <option value="">— TOUTES —</option>
        <?php foreach ($cities as $ci): ?>
          <option value="<?= htmlspecialchars($ci) ?>"
            <?= ($filterCity !== '' && strtoupper($filterCity) === strtoupper($ci)) ? 'selected' : '' ?>>
            <?= htmlspecialchars($ci) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>Recherche
      <input type="search"
             name="q"
             value="<?= htmlspecialchars($searchQ) ?>"
             class="input"
             style="min-width:220px"
             placeholder="Nom, ville, typologie…">
    </label>

    <label>Par page
      <select name="per" class="select" id="dir-per">
        <?php foreach ($perPageOpts as $n): ?>
          <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>>
            <?= $n ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>

    <div class="toolbar-actions">
      <button class="btn" type="submit">Appliquer</button>
      <a class="btn secondary"
         href="<?= htmlspecialchars($base) ?>/index.php?route=/directory"
         id="dir-resetBtn">
        Réinitialiser
      </a>
    </div>
    </form>
  </div>

  <?php if (!$rows): ?>
    <p class="muted" id="dir-empty">Aucune entreprise ne correspond aux filtres.</p>
  <?php else: ?>
    <div class="card directory-list-card" id="dir-card">
      <div class="directory-list-header">
        <h2>Liste des entreprises</h2>
      </div>

      <table>
        <thead>
          <tr>
            <th>Nom</th>
            <th>Ville</th>
            <th>Typologie</th>
            <th>Maison mère</th>
          </tr>
        </thead>
        <tbody id="dir-tbody">
          <?php foreach ($rows as $r): ?>
            <tr>
              <td data-label="Nom">
                <a
                  class="directory-link"
                  href="<?= htmlspecialchars($base) ?>/index.php?route=/company&id=<?= (int)$r['c_id'] ?>"
                  title="Ouvrir la fiche de <?= htmlspecialchars($r['c_name']) ?>"
                >
                  <?= htmlspecialchars($r['c_name']) ?>
                </a>
              </td>
              <td data-label="Ville" style="text-transform:uppercase;">
                <?= htmlspecialchars($r['c_postal_code'] . ' ' . $r['c_city']) ?>
              </td>
              <td data-label="Typologie" style="text-transform:uppercase;">
                <?= htmlspecialchars($r['typology_name']) ?>
              </td>
              <td data-label="Maison mère" style="text-transform:uppercase;">
                <?= htmlspecialchars($r['parent_name'] ?? '—') ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="pagination" id="dir-pagination">
        <?php if ($page > 1): ?>
          <a class="pill"
             href="<?= htmlspecialchars($base) ?>/index.php?route=/directory&page=1#dir-card">« Première</a>
          <a class="pill"
             href="<?= htmlspecialchars($base) ?>/index.php?route=/directory&page=<?= (int)($page-1) ?>#dir-card">‹ Préc.</a>
        <?php else: ?>
          <span class="pill disabled">« Première</span>
          <span class="pill disabled">‹ Préc.</span>
        <?php endif; ?>

        <span class="pill current" id="dir-pagebadge">
          Page <?= (int)$page ?> / <?= (int)$totalPages ?>
        </span>

        <?php if ($page < $totalPages): ?>
          <a class="pill"
             href="<?= htmlspecialchars($base) ?>/index.php?route=/directory&page=<?= (int)($page+1) ?>#dir-card">Suiv. ›</a>
          <a class="pill"
             href="<?= htmlspecialchars($base) ?>/index.php?route=/directory&page=<?= (int)$totalPages ?>#dir-card">Dernière »</a>
        <?php else: ?>
          <span class="pill disabled">Suiv. ›</span>
          <span class="pill disabled">Dernière »</span>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</main>
<?php
$content = ob_get_clean();

include dirname(__DIR__, 2) . '/includes/layout.php';
