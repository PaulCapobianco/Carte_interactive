<?php
// site_carte_interactive_refacto/src/Views/Admin/ActivityRole.php
declare(strict_types=1);

/**
 * @var string      $base
 * @var string      $selfUrl
 * @var string      $routePath
 * @var array       $availableDates
 * @var string|null $selectedDate
 * @var bool        $showAllDates
 * @var bool        $hasSelection
 * @var array       $perAllowed
 * @var int         $per
 * @var int         $page
 * @var int         $totalRows
 * @var int         $totalPages
 * @var array       $logs
 */

$showAllDates = $showAllDates ?? false;
$hasSelection = $hasSelection ?? ($showAllDates || $selectedDate);

$title     = 'Admin • Journal des rôles / actions';
$heroTitle = 'Journal des actions administratives';
$styles    = ['activity-role.css', 'admin-pagination.css'];
$bodyClass = 'page-admin-logs';

ob_start();
?>

<main class="page page-admin-logs">

  <form class="bar" method="get" action="<?= htmlspecialchars($base) ?>/index.php" style="align-items:flex-end">
    <input type="hidden" name="route" value="<?= htmlspecialchars($routePath) ?>">

    <div class="bar-inline">
      <label>Date
        <select name="date" onchange="this.form.submit()">
          <option value="all" <?= $showAllDates ? 'selected' : '' ?>>Toutes les dates</option>
          <?php if (!$availableDates): ?>
            <option value="" <?= !$showAllDates ? 'selected' : '' ?>>—</option>
          <?php else: ?>
            <?php foreach ($availableDates as $d):
              $label = '';
              try {
                $tmp = \DateTimeImmutable::createFromFormat('Y-m-d', $d);
                $label = $tmp ? $tmp->format('d/m/Y') : $d;
              } catch (\Throwable $e) {
                $label = $d;
              }
            ?>
              <option
                value="<?= htmlspecialchars($d) ?>"
                <?= (!$showAllDates && $d === $selectedDate) ? 'selected' : '' ?>
              >
                <?= htmlspecialchars($label) ?>
              </option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </label>

      <label>Par page
        <select name="per" onchange="this.form.submit()">
          <?php foreach ($perAllowed as $opt): ?>
            <option value="<?= (int)$opt ?>" <?= $per === (int)$opt ? 'selected' : '' ?>>
              <?= (int)$opt ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div class="bar-actions">
      <?php if ($showAllDates || $selectedDate): ?>
        <?php
          $exportQuery = [
            'route'  => $routePath,
            'date'   => $showAllDates ? 'all' : $selectedDate,
            'per'    => $per,
            'export' => 'xls',
          ];
          $exportUrl = $base . '/index.php?' . http_build_query($exportQuery);

          if ($showAllDates) {
              $exportLabelDate = 'Toutes les dates';
          } else {
              try {
                  $tmpExport = new \DateTimeImmutable($selectedDate);
                  $exportLabelDate = $tmpExport->format('d/m/Y');
              } catch (\Throwable $e) {
                  $exportLabelDate = $selectedDate;
              }
          }
        ?>
        <a class="btn" href="<?= htmlspecialchars($exportUrl) ?>">
          📥 Exporter Excel (<?= htmlspecialchars($exportLabelDate) ?>)
        </a>
      <?php endif; ?>
      <a class="btn secondary" href="<?= htmlspecialchars($selfUrl) ?>">↻ Actualiser</a>
    </div>
  </form>

  <?php if (empty($availableDates)): ?>
    <p class="muted">Aucune action enregistrée.</p>

  <?php elseif (!$showAllDates && !$selectedDate): ?>
    <p class="muted">Aucune date valide détectée.</p>

  <?php else: ?>

  <?php
    if ($showAllDates) {
      $displayDate = 'Toutes les dates';
    } else {
      try {
        $tmp = new \DateTimeImmutable($selectedDate);
        $displayDate = $tmp->format('d/m/Y');
      } catch (\Throwable $e) {
        $displayDate = $selectedDate;
      }
    }
  ?>

  <section class="card logs-card" id="activity-logs-list">
    <div class="logs-card-header">
      <?php
        $titleText = $showAllDates
          ? 'Affichage : toutes les dates'
          : 'Affichage du ' . htmlspecialchars($displayDate);
      ?>
      <h2><?= $titleText ?></h2>
    </div>

    <?php if (!$logs): ?>
      <p class="muted"><?= $showAllDates ? 'Aucune action enregistrée.' : 'Aucune action pour cette date.' ?></p>
    <?php else: ?>
      <div class="table-wrap table-responsive">
        <table>
          <thead>
            <tr>
              <th>Horodatage</th>
              <th>Action</th>
              <th>Effectué par</th>
              <th>Ciblé</th>
              <th>Ancien rôle</th>
              <th>Nouveau rôle</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $log): ?>
              <tr>
                <td data-label="Horodatage">
                  <?php
                    $created = (string)($log['created_at'] ?? '');
                    $createdLabel = $created;
                    if ($created !== '') {
                      try {
                        $dt = new \DateTimeImmutable($created);
                        $createdLabel = $dt->format('d/m/Y H:i:s');
                      } catch (\Throwable $e) {
                        $createdLabel = $created;
                      }
                    }
                  ?>
                  <?= htmlspecialchars($createdLabel) ?>
                </td>
                <td data-label="Action">
                  <?= htmlspecialchars((string)($log['action_label'] ?? $log['action_type'] ?? '')) ?>
                </td>
                <td data-label="Effectué par">
                  <?php
                    $actorName = trim((string)($log['actor_name'] ?? ''));
                    if ($actorName === '') {
                        $actorName = trim((string)($log['actor_email'] ?? ''));
                    }
                  ?>
                  <div class="user-cell">
                    <span class="user-cell__name"><?= $actorName !== '' ? htmlspecialchars($actorName) : '—' ?></span>
                  </div>
                </td>
                <td data-label="Ciblé">
                  <?php
                    $targetName = trim((string)($log['target_name'] ?? ''));
                    if ($targetName === '') {
                        $targetName = trim((string)($log['target_email'] ?? ''));
                    }
                  ?>
                  <div class="user-cell">
                    <span class="user-cell__name"><?= $targetName !== '' ? htmlspecialchars($targetName) : '—' ?></span>
                  </div>
                </td>
                <td data-label="Ancien rôle">
                  <?= htmlspecialchars((string)($log['old_role'] ?: '-')) ?>
                </td>
                <td data-label="Nouveau rôle">
                  <?= htmlspecialchars((string)($log['new_role'] ?: '-')) ?>
                </td>
                <td data-label="IP">
                  <?= htmlspecialchars((string)($log['ip_address'] ?: '')) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($hasSelection && $totalPages > 1): ?>
        <div class="pagination">
          <?php
            $mk = function (int $p) use ($selfUrl, $showAllDates, $selectedDate, $per): string {
                $qs = [
                    'date' => $showAllDates ? 'all' : $selectedDate,
                    'per'  => $per,
                    'page' => $p,
                ];
                return $selfUrl . '&' . http_build_query($qs) . '#activity-logs-list';
            };
          ?>
          <?php if ($page > 1): ?>
            <a class="pill" href="<?= htmlspecialchars($mk(1)) ?>">« Première</a>
            <a class="pill" href="<?= htmlspecialchars($mk($page - 1)) ?>">‹ Préc.</a>
          <?php else: ?>
            <span class="pill disabled">« Première</span>
            <span class="pill disabled">‹ Préc.</span>
          <?php endif; ?>

          <span class="pill current">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>

          <?php if ($page < $totalPages): ?>
            <a class="pill" href="<?= htmlspecialchars($mk($page + 1)) ?>">Suiv. ›</a>
            <a class="pill" href="<?= htmlspecialchars($mk($totalPages)) ?>">Dernière »</a>
          <?php else: ?>
            <span class="pill disabled">Suiv. ›</span>
            <span class="pill disabled">Dernière »</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</main>

<?php
$content = ob_get_clean();

/* Layout commun */
include dirname(__DIR__, 3) . '/includes/layout.php';
