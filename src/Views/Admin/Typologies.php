<?php
declare(strict_types=1);

/**
 * Vue d’administration des typologies (possibilité de créer, supprimer, réassigner).
 * Les données attendues :
 * - string $base
 * - array  $typologies
 * - string $error
 * - string $ok
 * - array|null $pending
 * - string $csrfToken
 */

$title     = 'Typologies';
$styles    = ['typologies.css'];
$bodyClass = 'page-admin-typologies';

ob_start();
?>
<main class="page">
  <?php if ($error !== ''): ?>
    <div class="alert error">
      <?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <?php if ($ok !== ''): ?>
    <div class="alert ok">
      <?= htmlspecialchars($ok, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <?php if ($pending): ?>
    <div class="panel">
      <h3>Cette typologie ne peut pas être supprimée directement</h3>
      <p>
        La typologie
        <strong><?= htmlspecialchars((string)$pending['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong>
        est encore rattachée à
        <strong><?= (int)$pending['count'] ?></strong> entreprise(s).
      </p>

      <?php if (!empty($pending['otherTypologies'])): ?>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
          <input type="hidden" name="reassign_and_delete" value="1">
          <input type="hidden" name="id" value="<?= (int)$pending['id'] ?>">

          <label for="new_typology">Réassigner ces entreprises vers</label>
          <select id="new_typology" name="new_typology" required>
            <option value="">— Choisir une typologie —</option>
            <?php foreach ($pending['otherTypologies'] as $os): ?>
              <option value="<?= (int)$os['typo_id'] ?>">
                <?= htmlspecialchars((string)$os['typo_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>

          <button type="submit" class="btn">
            ✔ <span>Réassigner &amp; supprimer</span>
          </button>
        </form>
      <?php else: ?>
        <p class="hint">
          Aucune autre typologie disponible pour la réassignation. Crée une nouvelle typologie avant de revenir.
        </p>
      <?php endif; ?>

      <form
        method="post"
        class="inline"
        onsubmit="return confirm('Cette action supprimera toutes les entreprises liées à cette typologie, puis la typologie elle-même. Continuer ?');"
      >
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <input type="hidden" name="delete_all_companies_and_typology" value="1">
        <input type="hidden" name="id" value="<?= (int)$pending['id'] ?>">
        <input type="hidden" name="force_delete" value="1">

        <button type="submit" class="btn btn-danger">
          <span>Tout supprimer (entreprises + typologie)</span>
        </button>
        <a class="btn secondary" href="<?= htmlspecialchars($base) ?>/index.php?route=/admin/typologies">
          Annuler
        </a>
      </form>
      <p class="hint" style="margin-top:8px;">
        Astuce : réassigne les entreprises vers une typologie neutre, puis supprime la typologie vide.
      </p>
    </div>
  <?php endif; ?>

  <div class="card card-add-typology">
    <h2>Ajouter une typologie</h2>
    <form method="post" class="grid" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
      <input type="hidden" name="add" value="1">

      <label for="name">Nom de la typologie</label>
      <input
        id="name"
        name="name"
        type="text"
        placeholder="ex. Foncière, Retail..."
        required
        value="<?= htmlspecialchars((string)($_POST['name'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
      >

      <button type="submit" class="btn">
        Ajouter
      </button>
    </form>
  </div>

  <?php if ($typologies): ?>
    <div class="typologies-table-wrap">
      <table class="typologies-table">
        <thead>
          <tr>
            <th>Nom</th>
            <th class="actions-header">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($typologies as $s): ?>
            <tr>
              <td>
                <?= htmlspecialchars((string)$s['typo_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
              </td>
              <td class="actions">
                <form
                  method="post"
                  class="inline"
                  onsubmit="return confirm('Supprimer cette typologie ?');"
                >
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                  <input type="hidden" name="delete" value="1">
                  <input type="hidden" name="id" value="<?= (int)$s['typo_id'] ?>">

                  <button class="btn btn-danger" type="submit">
                    <span>Supprimer</span>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <p class="hint" style="margin-top:8px;">
      ⚠️ Si une typologie est utilisée, tu seras invité à réassigner ou à tout supprimer.
    </p>
  <?php else: ?>
    <div class="card">
      <p class="hint">Aucune typologie enregistrée pour le moment.</p>
    </div>
  <?php endif; ?>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 3) . '/includes/layout.php';
