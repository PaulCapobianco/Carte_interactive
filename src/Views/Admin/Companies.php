<?php
// site_carte_interactive_refacto/src/Views/Admin/Companies.php
declare(strict_types=1);

/**
 * Vue d’administration des entreprises :
 * - création d’une nouvelle entreprise (+ contact principal optionnel)
 * - filtrage / listing paginé
 * - actions groupées (réassignation de typologie, suppression)
 * - export CSV du résultat filtré
 *
 * Variables fournies par le contrôleur :
 * @var string $base
 * @var string $selfUrl
 * @var string $exportUrlBase
 * @var string $csrfToken
 * @var string $error
 * @var string $ok
 * @var array  $typologies
 * @var string $filter_typology
 * @var string $filter_dept
 * @var string $filter_city
 * @var string $filter_parent
 * @var string $search_q
 * @var int    $per_page
 * @var int    $page
 * @var int    $total_pages
 * @var array  $rows
 * @var array  $deptOptions
 * @var array  $cities
 * @var array  $parentCompaniesList
 * @var string $query_for_export
 * @var string $view
 * @var array  $parentNames
 * @var array  $commercialsList
 */

if (!function_exists('admin_pretty_url_text')) {
    function admin_pretty_url_text(?string $u, int $max = 48): string {
        if (!$u) return '';
        $text = $u;
        $p = @parse_url($u);
        if ($p && isset($p['host'])) {
            $text = $p['host'] . ($p['path'] ?? '');
            $text = rtrim($text, '/');
        }
        if (mb_strlen($text) > $max) {
            $text = mb_substr($text, 0, $max - 1) . '…';
        }
        return $text;
    }
}

/* ==========================
   Variables pour le layout
   ========================== */
$title = 'Entreprises';
$bodyClass = 'page-admin-companies';
$styles = ['companies.css', 'admin-pagination.css']; // layout accepte maintenant un array
$heroHtml = ''; // pas de hero pour l’admin

ob_start();
?>
<main id="main" class="page">

  <?php if ($error): ?>
    <div class="alert error"><?= htmlspecialchars($error) ?></div>
  <?php elseif ($ok): ?>
    <div class="alert ok"><?= htmlspecialchars($ok) ?></div>
  <?php endif; ?>

  
  <div class="bar bar-filters">
    <?php
      $exportHref = $exportUrlBase . ($query_for_export ? ('?' . $query_for_export) : '');
    ?>
    <a href="<?= htmlspecialchars($exportHref) ?>" class="btn" title="Exporter le résultat filtré en CSV">
      📥 Exporter (Excel)
    </a>

    <span class="bar-spacer"></span>

    <form method="get" action="<?= htmlspecialchars($base) ?>/index.php" class="filters">
      <input type="hidden" name="route" value="/admin/companies">

      <label>Typologie
        <select name="typology" class="select" onchange="this.form.submit()">
          <option value="">— TOUTES —</option>
          <?php foreach ($typologies as $s): ?>
            <option
              value="<?= (int)$s['typo_id'] ?>"
              <?= ($filter_typology !== '' && (int)$filter_typology === (int)$s['typo_id']) ? 'selected' : '' ?>
            >
              <?= htmlspecialchars($s['typo_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Département
        <select name="dept" class="select" onchange="this.form.submit()">
          <option value="">— TOUS —</option>
          <?php foreach ($deptOptions as $opt): ?>
            <option
              value="<?= htmlspecialchars($opt['code']) ?>"
              <?= ($filter_dept !== '' && strtoupper($filter_dept) === strtoupper($opt['code'])) ? 'selected' : '' ?>
            >
              <?= htmlspecialchars($opt['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Ville
        <select name="city" class="select" onchange="this.form.submit()">
          <option value="">— TOUTES —</option>
          <?php foreach ($cities as $ci): ?>
            <option
              value="<?= htmlspecialchars($ci) ?>"
              <?= ($filter_city !== '' && strtoupper($filter_city) === strtoupper($ci)) ? 'selected' : '' ?>
            >
              <?= htmlspecialchars($ci) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Maison mère
        <select name="parent" class="select" onchange="this.form.submit()">
          <option value="">— TOUTES —</option>
          <option value="none" <?= $filter_parent === 'none' ? 'selected' : '' ?>>Sans maison mère</option>
          <?php foreach ($parentCompaniesList as $pc): ?>
            <option
              value="<?= (int)$pc['parent_id'] ?>"
              <?= ($filter_parent !== '' && (string)$filter_parent === (string)(int)$pc['parent_id']) ? 'selected' : '' ?>
            >
              <?= htmlspecialchars($pc['parent_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Recherche
        <input
          type="search"
          name="q"
          value="<?= htmlspecialchars($search_q) ?>"
          class="input"
          placeholder="Nom, ville, typologie…"
        >
      </label>

      <label>Par page
        <select name="per" class="select" onchange="this.form.submit()">
          <?php foreach ([10, 25, 50, 100] as $pp): ?>
            <option value="<?= $pp ?>" <?= $per_page === $pp ? 'selected' : '' ?>><?= $pp ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <div class="filters-actions">
        <button class="btn" type="submit">Appliquer</button>
        <a class="btn secondary" href="<?= htmlspecialchars($selfUrl) ?>">↻ Actualiser</a>
      </div>
    </form>
  </div>

  <?php if ($filter_typology !== '' && ctype_digit($filter_typology) && (int)$filter_typology > 0): ?>
    <form method="post" action="<?= htmlspecialchars($selfUrl) ?>" class="bar">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
      <input type="hidden" name="action" value="reassign_typology_quick">
      <input type="hidden" name="from_typology" value="<?= (int)$filter_typology ?>">
      <strong>
        Réassigner toutes les entreprises de la typologie “<?php
          $sn = array_values(array_filter(
            $typologies,
            fn($x) => (int)$x['typo_id'] === (int)$filter_typology
          ));
          echo htmlspecialchars($sn ? $sn[0]['typo_name'] : '#' . $filter_typology);
        ?>” vers :
      </strong>
      <select name="to_typology" required class="select">
        <option value="">— Choisir une typologie —</option>
        <?php foreach ($typologies as $s): if ((int)$s['typo_id'] === (int)$filter_typology) continue; ?>
          <option value="<?= (int)$s['typo_id'] ?>"><?= htmlspecialchars($s['typo_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn" type="submit" data-confirm-message="Réassigner toutes les entreprises de cette typologie ?">
        ✔ Réassigner toute cette typologie
      </button>
    </form>
  <?php endif; ?>

  <div class="card card-add-company">
    <h2 style="margin-top:0">Ajouter une entreprise</h2>
    <?php if (!$typologies): ?>
      <p style="color:#b91c1c">Aucune typologie en base. Ajoute d’abord des typologies.</p>
      <p><a href="<?= htmlspecialchars($base) ?>/index.php?route=/admin/typologies" class="btn">Ajouter une typologie</a></p>
    <?php else: ?>
      <form method="post" action="<?= htmlspecialchars($selfUrl) ?>" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="create">

        <div class="form-grid">
          <div>
            <label>Nom *</label>
            <input class="input" name="name" required placeholder="Nom de l’entreprise">
          </div>

          <div>
            <label>Typologie *</label>
            <select class="select" name="typology_id" required>
              <option value="">—</option>
              <?php foreach($typologies as $s): ?>
                <option value="<?= (int)$s['typo_id'] ?>"><?= htmlspecialchars($s['typo_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label>Activité</label>
            <input class="input" name="activity" placeholder="ex: Centre commercial, galerie marchande…">
          </div>

          <div>
            <label>Maison mère</label>
            <select class="select" name="parent_name">
              <option value="">— Sélectionner une maison mère —</option>
              <?php foreach ($parentCompaniesList as $pc): ?>
                <?php $parentLabel = (string)($pc['parent_name'] ?? ''); ?>
                <?php if ($parentLabel === '') continue; ?>
                <option value="<?= htmlspecialchars($parentLabel) ?>">
                  <?= htmlspecialchars($parentLabel) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label>Adresse *</label>
            <input class="input" name="address" required placeholder="Numéro + rue">
          </div>

          <div>
            <label>Ville *</label>
            <input class="input" name="city" required placeholder="ex: Marseille">
          </div>

          <div>
            <label>Code postal *</label>
            <input class="input" name="postal" required placeholder="ex: 13008">
          </div>

          <div>
            <label>Téléphone</label>
            <input class="input" name="phone" type="text" placeholder="ex: 0491123456">
          </div>

          <div>
            <label>Email</label>
            <input class="input" name="email" type="email" placeholder="ex: contact@entreprise.com">
          </div>

          <div>
            <label>Site internet</label>
            <input class="input" name="website" type="url" placeholder="https://...">
          </div>

          <div>
            <label>Commercial</label>
            <input class="input" name="commercials" list="commercials-list" placeholder="Nom du ou des commerciaux">
            <?php if (!empty($commercialsList)): ?>
              <datalist id="commercials-list">
                <?php foreach ($commercialsList as $cm): ?>
                  <?php if (!empty($cm['c_commercials'])): ?>
                    <option value="<?= htmlspecialchars($cm['c_commercials']) ?>"></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </datalist>
            <?php endif; ?>
          </div>

          <div>
            <label>Taux de reversement (%)</label>
            <input class="input" name="reverse_rate" type="number" min="0" max="100" step="0.01" placeholder="ex: 12.50">
          </div>

          <div>
            <label>Centre en gestion</label>
            <select class="select" name="is_managed">
              <option value="0">Non</option>
              <option value="1">Oui</option>
            </select>
          </div>

          <div>
            <label>Nombre d’emplacements</label>
            <input class="input" name="nb_spots" type="number" min="0" step="1" placeholder="ex: 25">
          </div>

          <div style="grid-column:1 / -1">
            <label>Notes</label>
            <textarea class="input" name="notes" rows="3" placeholder="Informations complémentaires"></textarea>
          </div>

          <div style="grid-column:1 / -1; margin-top:8px;">
            <strong>Contact principal (facultatif)</strong>
          </div>

          <div>
            <label>Nom du contact</label>
            <input class="input" name="contact_name" placeholder="Nom du contact principal">
          </div>

          <div>
            <label>Email du contact</label>
            <input class="input" type="email" name="contact_email" placeholder="ex: prenom.nom@entreprise.com">
          </div>

          <div>
            <label>Téléphone du contact</label>
            <input class="input" name="contact_phone" placeholder="ex: 0612345678">
          </div>
        </div>

        <button type="submit" class="btn" style="margin-top:12px">Ajouter</button>
      </form>
    <?php endif; ?>
  </div>

  <form id="bulkForm" method="post" action="<?= htmlspecialchars($selfUrl) ?>">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
    <div class="bar bulk-actions">
      <strong>Actions groupées :</strong>
      <span>Réassigner la sélection vers</span>
      <select name="new_typology" required class="select">
        <option value="">— Choisir une typologie —</option>
        <?php foreach ($typologies as $s): ?>
          <option value="<?= (int)$s['typo_id'] ?>"><?= htmlspecialchars($s['typo_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn" name="action" value="bulk_reassign" type="submit">Réassigner</button>

      <button class="btn btn-danger" name="action" value="bulk_delete" type="submit"
              data-confirm-message="Supprimer définitivement les entreprises sélectionnées ? Les contacts liés seront également supprimés."
              title="Supprimer la sélection">
        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
          <path fill="currentColor" d="M9 3h6a1 1 0 0 1 1 1v1h4a1 1 0 1 1 0 2h-1v12a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3V7H4a1 1 0 1 1 0-2h4V4a1 1 0 0 1 1-1Zm1 2h6v1H10ZM7 7v12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V7H7Zm3 3a1 1 0 0 1 1 1v6a1 1 0 1 1-2 0v-6a1 1 0 0 1 1-1Zm4 0a1 1 0 0 1 1 1v6a1 1 0 1 1-2 0v-6a1 1 0 0 1 1-1Z"/>
        </svg>
        <span>Supprimer</span>
      </button>
    </div>
  </form>

  <div class="card card-companies-list" id="companies-list">
    <h2 style="margin-top:0">Liste des entreprises</h2>

    <?php if (!$rows): ?>
      <p>Aucune entreprise trouvée.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table>
          <thead>
            <tr>
              <th class="col-check">
                <span class="col-check-label">Tout sélectionner</span>
                <input type="checkbox" data-role="admin-companies-toggle-all">
              </th>
              <th class="col-nom">Nom</th>
              <th class="col-ville">Ville</th>
              <th class="col-typologie">Typologie</th>
              <th class="col-parent">Maison mère</th>
              <th class="col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td class="col-check" data-label="Sélection">
                  <input type="checkbox" name="selected_ids[]" value="<?= (int)$r['c_id'] ?>" form="bulkForm">
                </td>
                <td class="col-nom" data-label="Nom"><?= htmlspecialchars($r['c_name'] ?? '') ?></td>
                <td class="col-ville" data-label="Ville"><?= htmlspecialchars($r['c_city'] ?? '') ?></td>
                <td class="col-typologie" data-label="Typologie"><?= htmlspecialchars($r['typology'] ?? '') ?></td>
                <td class="col-parent" data-label="Maison mère"><?= htmlspecialchars((string)($r['parent_name'] ?? '—')) ?></td>
                <td class="col-actions" data-label="Actions">
                  <a class="btn" href="<?= htmlspecialchars($selfUrl) ?>&edit=<?= (int)$r['c_id'] ?>" title="Modifier">
                    Modifier
                  </a>
                  <form method="post" action="<?= htmlspecialchars($selfUrl) ?>" style="display:inline"
                        data-confirm-message="Supprimer définitivement cette entreprise ? Les contacts liés seront également supprimés.">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="action" value="delete_company">
                    <input type="hidden" name="c_id" value="<?= (int)$r['c_id'] ?>">
                    <button class="btn btn-danger" type="submit" title="Supprimer">
                      <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="currentColor" d="M9 3h6a1 1 0 0 1 1 1v1h4a1 1 0 1 1 0 2h-1v12a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3V7H4a1 1 0 1 1 0-2h4V4a1 1 0 0 1 1-1Zm1 2h6v1H10ZM7 7v12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V7H7Zm3 3a1 1 0 0 1 1 1v6a1 1 0 1 1-2 0v-6a1 1 0 0 1 1-1Zm4 0a1 1 0 0 1 1 1v6a1 1 0 1 1-2 0v-6a1 1 0 0 1 1-1Z"/>
                      </svg>
                      <span>Supprimer</span>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="pagination" style="margin-top:10px;">
        <?php
          $baseUrl = $base . '/index.php';
          $qs_base = array_filter([
            'route'    => '/admin/companies',
            'typology' => ($filter_typology !== '' ? $filter_typology : null),
            'q'        => ($search_q      !== '' ? $search_q      : null),
            'city'     => ($filter_city   !== '' ? $filter_city   : null),
            'dept'     => ($filter_dept   !== '' ? $filter_dept   : null),
            'parent'   => ($filter_parent !== '' ? $filter_parent : null),
            'per'      => $per_page !== 25 ? $per_page : null,
          ]);

          $makeLink = function(int $p) use ($baseUrl, $qs_base): string {
            $qs = $qs_base;
            $qs['page'] = $p;
            return $baseUrl . '?' . http_build_query($qs) . '#companies-list';
          };
        ?>

        <?php if ($page > 1): ?>
          <a class="pill" href="<?= htmlspecialchars($makeLink(1)) ?>">« Première</a>
          <a class="pill" href="<?= htmlspecialchars($makeLink($page - 1)) ?>">‹ Préc.</a>
        <?php else: ?>
          <span class="pill disabled">« Première</span>
          <span class="pill disabled">‹ Préc.</span>
        <?php endif; ?>

        <span class="pill current">Page <?= (int)$page ?> / <?= (int)$total_pages ?></span>

        <?php if ($page < $total_pages): ?>
          <a class="pill" href="<?= htmlspecialchars($makeLink($page + 1)) ?>">Suiv. ›</a>
          <a class="pill" href="<?= htmlspecialchars($makeLink($total_pages)) ?>">Dernière »</a>
        <?php else: ?>
          <span class="pill disabled">Suiv. ›</span>
          <span class="pill disabled">Dernière »</span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</main>
<?php
$content = ob_get_clean();

// Layout racine : /site_carte_interactive_Mroad_client/includes/layout.php
include dirname(__DIR__, 3) . '/includes/layout.php';
