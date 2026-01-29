<?php
// site_carte_interactive_refacto/src/Views/Admin/SessionLogs.php
declare(strict_types=1);

/**
 * Vue d’administration : consultation des logs de session (connexions / déconnexions).
 *
 * Variables fournies par le contrôleur :
 * @var string      $base
 * @var string      $selfUrl
 * @var array       $availableDates
 * @var string|null $selectedDate
 * @var bool        $showAllDates
 * @var bool        $hasSelection
 * @var array       $perAllowed
 * @var int         $per
 * @var int         $page
 * @var int         $totalRows
 * @var int         $totalPages
 * @var array       $rows
 */

$showAllDates = $showAllDates ?? false;
$hasSelection = $hasSelection ?? ($showAllDates || $selectedDate);

$title = 'Admin • Logs de session';
$styles = ['session-logs.css', 'admin-pagination.css'];
$bodyClass = 'page-admin-session-logs';
$heroTitle = 'Logs de connexion et déconnexion';

ob_start();
?>

<main class="page">
  <?php if (!$availableDates): ?>
    <section class="card">
      <p class="muted">Aucun log de session pour l’instant.</p>
    </section>
  <?php else: ?>

      <form class="bar" method="get" action="<?= htmlspecialchars($base) ?>/index.php">
        <input type="hidden" name="route" value="/admin/session-logs">

        <div class="bar-inline">
          <label>Date
            <select name="date" onchange="this.form.submit()">
              <option value="all" <?= $showAllDates ? 'selected' : '' ?>>Toutes les dates</option>
              <?php foreach ($availableDates as $d): ?>
                <?php
                  $label = $d;
                  try {
                    $tmp = new \DateTimeImmutable($d);
                    $label = $tmp->format('d/m/Y');
                  } catch (\Throwable $e) {
                    // ignore
                  }
                ?>
                <option value="<?= htmlspecialchars($d) ?>" <?= (!$showAllDates && $d === $selectedDate) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($label) ?>
                </option>
              <?php endforeach; ?>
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
          <?php if ($hasSelection): ?>
            <?php
              $exportQuery = [
                'route'   => '/admin/session-logs',
                'date'    => $showAllDates ? 'all' : $selectedDate,
                'per'     => $per,
                'export'  => 'xls',
              ];
              $exportUrl = $selfUrl . '&' . http_build_query($exportQuery);
              $exportLabel = 'Toutes les dates';
              if (!$showAllDates) {
                try {
                  $tmpLabel = new \DateTimeImmutable($selectedDate);
                  $exportLabel = $tmpLabel->format('d/m/Y');
                } catch (\Throwable $e) {
                  $exportLabel = $selectedDate ?: 'Date inconnue';
                }
              }
            ?>
            <a class="btn" href="<?= htmlspecialchars($exportUrl) ?>">
              📥 Exporter Excel (<?= htmlspecialchars($exportLabel) ?>)
            </a>
          <?php endif; ?>
          <a class="btn secondary" href="<?= htmlspecialchars($selfUrl) ?>">↻ Actualiser</a>
        </div>
      </form>


    <?php if (!$hasSelection): ?>
      <section class="card">
        <p class="muted">Aucune date sélectionnée.</p>
      </section>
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

      <section class="card logs-card" id="session-logs-list">
        <div class="logs-card-header">
          <h2><?= $showAllDates ? 'Affichage : toutes les dates' : 'Affichage du ' . htmlspecialchars($displayDate) ?></h2>
        </div>

        <?php if (!$rows): ?>
          <p class="muted"><?= $showAllDates ? 'Aucun événement enregistré.' : 'Aucun événement pour cette date.' ?></p>
        <?php else: ?>
          <div class="table-wrap table-responsive">
            <table>
              <thead>
                <tr>
                  <th>Horodatage</th>
                  <th>Type</th>
                  <th>Utilisateur</th>
                  <th>Adresse IP</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $r): ?>
                  <tr>
                    <td data-label="Horodatage"><?= htmlspecialchars((string)$r['ts']) ?></td>
                    <td data-label="Type"><?= htmlspecialchars((string)$r['type']) ?></td>
                    <td data-label="Utilisateur"><?= htmlspecialchars((string)$r['user']) ?></td>
                    <td data-label="Adresse IP"><?= htmlspecialchars((string)$r['ip']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <?php if ($totalPages > 1): ?>
            <div class="pagination">
              <?php
                $mk = function (int $p) use ($selfUrl, $showAllDates, $selectedDate, $per): string {
                  $qs = [
                    'route' => '/admin/session-logs',
                    'date'  => $showAllDates ? 'all' : $selectedDate,
                    'per'   => $per,
                    'page'  => $p,
                  ];
                  return $selfUrl . '&' . http_build_query($qs) . '#session-logs-list';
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
  <?php endif; ?>
</main>

<?php
$content = ob_get_clean();
include dirname(__DIR__, 3) . '/includes/layout.php';
