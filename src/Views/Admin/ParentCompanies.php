<?php
declare(strict_types=1);

/**
 * Vue admin « Maisons mères ».
 *
 * Variables attendues :
 * - $base
 * - $parents
 * - $editingParent
 * - $pending
 * - $error
 * - $ok
 * - $csrfToken
 * - $perPageOptions
 * - $perPage
 * - $totalPages
 * - $page
 */

$title = 'Maisons mères';
$styles = ['companies.css', 'parent-companies.css', 'admin-pagination.css'];
$bodyClass = 'page-admin-parent-companies';
ob_start();
?>
<main class="page">
  <section class="admin-alerts">
    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($ok !== ''): ?>
      <div class="alert alert-ok"><?= htmlspecialchars($ok) ?></div>
    <?php endif; ?>
  </section>

  <?php if ($pending): ?>
    <div class="card card-warning">
      <h2>Suppression impossible pour l’instant</h2>
      <p>
        La maison mère <strong><?= htmlspecialchars((string)$pending['parent']['parent_name']) ?></strong>
        est associée à <strong><?= (int)$pending['company_count'] ?></strong> entreprise(s).
        Sélectionne une destination pour ces entreprises avant suppression.
      </p>
      <form method="post" class="stacked-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="reassign_delete">
        <input type="hidden" name="parent_id" value="<?= (int)$pending['parent']['parent_id'] ?>">

        <label for="new_parent_id">Réaffecter vers :</label>
        <select id="new_parent_id" name="new_parent_id" required>
          <option value="none">— Aucune maison mère (détacher) —</option>
          <?php foreach ($pending['others'] ?? [] as $other): ?>
            <option value="<?= (int)$other['parent_id'] ?>">
              <?= htmlspecialchars($other['parent_name']) ?> (<?= (int)$other['company_count'] ?>)
            </option>
          <?php endforeach; ?>
        </select>

        <div class="form-actions">
          <button type="submit" class="btn">✔ Réaffecter puis supprimer</button>
        </div>
        <p class="hint">
          Tu peux aussi choisir « Aucune maison mère » pour détacher les entreprises avant suppression.
        </p>
      </form>
    </div>
  <?php endif; ?>

  <div class="card card-form">
    <h2><?= isset($editingParent['parent_id']) ? 'Modifier la maison mère' : 'Ajouter une maison mère' ?></h2>
    <form method="post" autocomplete="off" class="stacked-form">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
      <input type="hidden" name="action" value="save_parent">
      <?php if (isset($editingParent['parent_id'])): ?>
        <input type="hidden" name="parent_id" value="<?= (int)$editingParent['parent_id'] ?>">
      <?php endif; ?>

      <div class="form-grid">
        <?php $prefill = $editingParent ?? []; ?>
        <label>
          Nom *
          <input name="parent_name" id="parent_name" placeholder="Nom de la maison mère" required value="<?= htmlspecialchars((string)($prefill['parent_name'] ?? '')) ?>">
        </label>
        <label>
          Adresse
          <input name="address" id="address" placeholder="Ex : 12 rue de l’Exemple" value="<?= htmlspecialchars((string)($prefill['address'] ?? '')) ?>">
        </label>
        <label>
          Code postal
          <input name="postal_code" id="postal_code" placeholder="Ex : 13001" value="<?= htmlspecialchars((string)($prefill['postal_code'] ?? '')) ?>">
        </label>
        <label>
          Ville
          <input name="city" id="city" placeholder="Ex : Marseille" value="<?= htmlspecialchars((string)($prefill['city'] ?? '')) ?>">
        </label>
        <label>
          Téléphone
          <input name="phone" id="phone" placeholder="Ex : 04 84 49 25 10" value="<?= htmlspecialchars((string)($prefill['phone'] ?? '')) ?>">
        </label>
        <label>
          Email
          <input name="email" id="email" type="email" placeholder="contact@entreprise.com" value="<?= htmlspecialchars((string)($prefill['email'] ?? '')) ?>">
        </label>
        <label>
          Site web
          <input name="website" id="website" type="url" placeholder="https://example.com" value="<?= htmlspecialchars((string)($prefill['website'] ?? '')) ?>">
        </label>
        <label class="notes-field">
          Notes
          <textarea name="notes" id="notes" rows="3"><?= htmlspecialchars((string)($prefill['notes'] ?? '')) ?></textarea>
        </label>
      </div>

      <div class="form-actions">
        <?php if (isset($editingParent['parent_id'])): ?>
          <a class="btn secondary" href="<?= htmlspecialchars($base) ?>/index.php?route=/admin/parent-companies">Annuler</a>
        <?php endif; ?>
        <button type="submit" class="btn"><?= isset($editingParent['parent_id']) ? 'Mettre à jour' : 'Ajouter' ?></button>
      </div>
    </form>
  </div>

  <?php if (!$parents): ?>
    <div class="card">
      <h2>Liste des maisons mères</h2>
      <p class="hint">Aucune maison mère enregistrée.</p>
    </div>
  <?php else: ?>
    <div class="card card-companies-list" id="parent-companies-list">
      <header class="list-header">
        <h2 class="list-title">Liste des maisons mères</h2>
        <form method="get" class="form-inline">
          <input type="hidden" name="route" value="/admin/parent-companies">
          <label>
            Par page
            <select name="per" class="select" onchange="this.form.submit()">
              <?php foreach ($perPageOptions as $opt): ?>
                <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </form>
      </header>

      <div class="table-responsive">
        <table>
          <thead>
            <tr>
              <th>Nom</th>
              <th>Entreprises liées</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($parents as $parent): ?>
              <tr>
                <td data-label="Nom"><?= htmlspecialchars($parent['parent_name']) ?></td>
                <td data-label="Entreprises liées"><?= (int)$parent['company_count'] ?></td>
                <td data-label="Actions">
                  <a class="btn" href="<?= htmlspecialchars($base) ?>/index.php?route=/admin/parent-companies&edit=<?= (int)$parent['parent_id'] ?>">Modifier</a>
                  <form method="post" class="inline"
                        onsubmit="return confirm('Supprimer cette maison mère ?');">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="action" value="request_delete">
                    <input type="hidden" name="parent_id" value="<?= (int)$parent['parent_id'] ?>">
                    <button type="submit" class="btn btn-danger">Supprimer</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalPages > 1): ?>
        <div class="pagination">
          <?php
            $baseUrl = $base . '/index.php';
            $qs_base = array_filter([
              'route' => '/admin/parent-companies',
              'per'   => $perPage !== 10 ? $perPage : null,
            ]);
            $makeLink = function (int $p) use ($baseUrl, $qs_base): string {
              $qs = $qs_base;
              $qs['page'] = $p;
              return $baseUrl . '?' . http_build_query($qs) . '#parent-companies-list';
            };
          ?>

          <?php if ($page > 1): ?>
            <a class="pill" href="<?= htmlspecialchars($makeLink(1)) ?>">« Première</a>
            <a class="pill" href="<?= htmlspecialchars($makeLink($page - 1)) ?>">‹ Préc.</a>
          <?php else: ?>
            <span class="pill disabled">« Première</span>
            <span class="pill disabled">‹ Préc.</span>
          <?php endif; ?>

          <span class="pill current">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>

          <?php if ($page < $totalPages): ?>
            <a class="pill" href="<?= htmlspecialchars($makeLink($page + 1)) ?>">Suiv. ›</a>
            <a class="pill" href="<?= htmlspecialchars($makeLink($totalPages)) ?>">Dernière »</a>
          <?php else: ?>
            <span class="pill disabled">Suiv. ›</span>
            <span class="pill disabled">Dernière »</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 3) . '/includes/layout.php';
