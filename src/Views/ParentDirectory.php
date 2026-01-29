<?php
// site_carte_interactive_refacto/src/Views/ParentDirectory.php
declare(strict_types=1);

/**
 * Vue « Maisons mères » : liste paginée simple.
 * Le layout commun injecte le hero / header / footer via includes/layout.php.
 */

$title = 'Annuaire des maisons mères';
$styles = ['directory.css'];
$bodyClass = 'page-parent-directory';

ob_start();
?>
<main class="page" id="top">
  <div class="card directory-list-card" style="max-width:1120px;margin:0 auto;">
    <div class="directory-list-header">
      <form method="get" class="directory-header-form">
        <input type="hidden" name="route" value="/parent-directory">
        <label>
          <span>Par page</span>
          <select name="per" class="select" onchange="this.form.submit()">
            <?php foreach ($perOpts as $opt): ?>
              <option value="<?= (int)$opt ?>" <?= $per === (int)$opt ? 'selected' : '' ?>><?= (int)$opt ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </form>
      <h2>Maisons mères</h2>
    </div>

    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Nom</th>
            <th>Ville</th>
            <th>CP</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$parents): ?>
            <tr><td colspan="3" class="muted" style="text-align:center;">Aucune maison mère</td></tr>
          <?php else: ?>
            <?php foreach ($parents as $p): ?>
              <tr>
                <td data-label="Nom">
                  <a
                    class="directory-link"
                    href="<?= htmlspecialchars($base) ?>/index.php?route=/parent-company&id=<?= (int)$p['parent_id'] ?>"
                    title="Voir la fiche de <?= htmlspecialchars((string)$p['parent_name']) ?>"
                  >
                    <?= htmlspecialchars((string)$p['parent_name']) ?>
                  </a>
                </td>
                <td data-label="Ville"><?= htmlspecialchars((string)($p['city'] ?? '')) ?></td>
                <td data-label="CP"><?= htmlspecialchars((string)($p['postal_code'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div class="pagination">
        <?php
          $baseUrl = $base . '/index.php';
          $qsBase = ['route' => '/parent-directory', 'per' => $per];
          $mk = function(int $p) use ($baseUrl, $qsBase): string {
            $qs = $qsBase;
            $qs['page'] = $p;
            return $baseUrl . '?' . http_build_query($qs) . '#top';
          };
        ?>
        <?php if ($page > 1): ?>
          <a class="pill" href="<?= htmlspecialchars($mk(1)) ?>">« Première</a>
          <a class="pill" href="<?= htmlspecialchars($mk($page-1)) ?>">‹ Préc.</a>
        <?php else: ?>
          <span class="pill disabled">« Première</span>
          <span class="pill disabled">‹ Préc.</span>
        <?php endif; ?>
        <span class="pill current">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
        <?php if ($page < $totalPages): ?>
          <a class="pill" href="<?= htmlspecialchars($mk($page+1)) ?>">Suiv. ›</a>
          <a class="pill" href="<?= htmlspecialchars($mk($totalPages)) ?>">Dernière »</a>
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

include dirname(__DIR__, 2) . '/includes/layout.php';
