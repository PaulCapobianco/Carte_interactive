<?php
declare(strict_types=1);

/**
 * Vue d’administration : historique des imports/exports.
 *
 * Variables attendues :
 * - string                         $base
 * - string                         $selfUrl
 * - array<int,int>                 $perAllowed
 * - int                            $per
 * - int                            $page
 * - int                            $totalRows
 * - int                            $totalPages
 * - array<int,array<string,mixed>> $rows
 * - array<int,string>              $availableDates
 * - string|null                    $selectedDate
 * - bool                           $showAllDates
 * - array<string,string>           $categoryOptions
 * - string                         $categoryFilter
 * - string                         $exportUrl
 * - array<string,string>           $actionLabels
 */

$showAllDates = $showAllDates ?? false;
$heroTitle    = 'Imports & exports';
$title        = 'Admin • Imports / exports';
$styles       = ['data-transfers.css', 'admin-pagination.css'];
$bodyClass    = 'page-admin-data-transfers';

$formatDate = static function (?string $value): string {
    if ($value === null) {
        return 'Date inconnue';
    }
    try {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($dt === false) {
            $dt = new \DateTimeImmutable($value);
        }
        return $dt->format('d/m/Y');
    } catch (\Throwable $e) {
        return $value;
    }
};

$dateSummary = $showAllDates
    ? 'Toutes les dates disponibles'
    : ($selectedDate !== null ? $formatDate($selectedDate) : 'Aucune date disponible');

ob_start();
?>
<main class="page">
  <section class="card logs-filter-card">
    <div class="card-title">
      <div>
        <h2>Filtres</h2>
        <p>Affichage du <?= htmlspecialchars($dateSummary) ?></p>
      </div>
      <a class="btn" href="<?= htmlspecialchars($exportUrl) ?>">📥 Exporter Excel</a>
    </div>

    <?php if (!$availableDates): ?>
      <p class="muted">Aucune donnée enregistrée pour l’instant.</p>
    <?php else: ?>
      <form class="filters-grid" method="get" action="<?= htmlspecialchars($base) ?>/index.php">
        <input type="hidden" name="route" value="/admin/data-transfers">

        <label class="field">
          <span>Date</span>
          <select name="date" onchange="this.form.submit()">
            <option value="all" <?= $showAllDates ? 'selected' : '' ?>>Toutes les dates</option>
            <?php foreach ($availableDates as $d): ?>
              <?php $label = $formatDate($d); ?>
              <option value="<?= htmlspecialchars($d) ?>" <?= (!$showAllDates && $selectedDate === $d) ? 'selected' : '' ?>>
                <?= htmlspecialchars($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="field">
          <span>Type d’export</span>
          <select name="category" onchange="this.form.submit()">
            <option value="" <?= $categoryFilter === '' ? 'selected' : '' ?>>Tous les types</option>
            <?php foreach ($categoryOptions as $key => $label): ?>
              <option value="<?= htmlspecialchars($key) ?>" <?= $categoryFilter === $key ? 'selected' : '' ?>>
                <?= htmlspecialchars($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="field">
          <span>Par page</span>
          <select name="per" onchange="this.form.submit()">
            <?php foreach ($perAllowed as $opt): ?>
              <option value="<?= (int)$opt ?>" <?= $per === (int)$opt ? 'selected' : '' ?>>
                <?= (int)$opt ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <div class="filters-actions">
          <button class="btn" type="submit">Appliquer</button>
          <a class="btn secondary" href="<?= htmlspecialchars($selfUrl) ?>">↻ Réinitialiser</a>
        </div>
      </form>
    <?php endif; ?>
  </section>

  <section class="card card-history" id="data-transfer-list">
    <div class="card-title between">
      <div>
        <h2>Historique des opérations</h2>
        <p>Affichage du <?= htmlspecialchars($dateSummary) ?></p>
      </div>
      <?php if ($totalPages > 1): ?>
        <span class="badge badge-page">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
      <?php endif; ?>
    </div>

    <?php if (!$rows): ?>
      <p class="muted">Aucune opération ne correspond aux filtres actuels.</p>
    <?php else: ?>
      <div class="table-wrap table-responsive">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Action</th>
              <th>Utilisateur</th>
              <th>Fichier</th>
              <th>Détails</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php
                $userName = trim((string)($row['user_name'] ?? ''), " \t\n\r\0\x0B");
                $userId   = $row['user_id'] ?? null;
                $isSystem = ($userName === '' && !$userId);

                if ($userName === '' && $userId) {
                    $userName = 'Utilisateur #' . (int)$userId;
                }

                $file      = (string)($row['file'] ?? '');
                $fileLabel = $file !== '' ? basename($file) : '—';
                $code      = $row['action_code'] ?? '';
                $label     = $actionLabels[$code] ?? $code;
              ?>
              <tr>
                <td data-label="Date"><?= htmlspecialchars((string)$row['created_label']) ?></td>
                <td data-label="Action"><?= htmlspecialchars((string)$label) ?></td>
                <td data-label="Utilisateur">
                  <div class="user-cell">
                    <span class="user-cell__name"><?= $isSystem ? 'Système' : htmlspecialchars($userName) ?></span>
                  </div>
                </td>
                <td data-label="Fichier">
                  <?php if ($file !== ''): ?>
                    <span title="<?= htmlspecialchars($file) ?>"><?= htmlspecialchars($fileLabel) ?></span>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td data-label="Détails">
                  <?php if (!empty($row['context_pretty'])): ?>
                    <pre class="ctx"><?= htmlspecialchars((string)$row['context_pretty']) ?></pre>
                  <?php elseif (!empty($row['context_raw'])): ?>
                    <code class="ctx"><?= htmlspecialchars((string)$row['context_raw']) ?></code>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalPages > 1): ?>
        <?php
          $mk = function (int $p) use ($selfUrl, $showAllDates, $selectedDate, $categoryFilter, $per): string {
              $qs = [
                  'date'     => $showAllDates ? 'all' : $selectedDate,
                  'category' => $categoryFilter,
                  'per'      => $per,
                  'page'     => $p,
              ];

              $qs = array_filter(
                  $qs,
                  static fn($v) => $v !== null && $v !== ''
              );

              return $selfUrl . '&' . http_build_query($qs) . '#data-transfer-list';
          };
        ?>
        <div class="pagination">
          <a class="btn" href="<?= htmlspecialchars($mk(1)) ?>" aria-label="Première page">« Première</a>
          <a class="btn" href="<?= htmlspecialchars($mk(max(1, $page - 1))) ?>" aria-label="Page précédente">‹ Préc.</a>
          <span class="badge">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
          <a class="btn" href="<?= htmlspecialchars($mk(min($totalPages, $page + 1))) ?>" aria-label="Page suivante">Suiv. ›</a>
          <a class="btn" href="<?= htmlspecialchars($mk($totalPages)) ?>" aria-label="Dernière page">Dernière »</a>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 3) . '/includes/layout.php';
