<?php
// src/Views/Admin/ParentCompanyShow.php
declare(strict_types=1);

/**
 * @var string $base
 * @var array  $parent
 * @var array  $companies
 */
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Admin • Maison mère</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/companies.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/parent-companies.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body class="page-admin-parent-companies detail">
  <?php include dirname(__DIR__, 3) . '/includes/header.php'; ?>

  <main class="page">
    <a class="btn secondary" href="<?= htmlspecialchars($base) ?>/index.php?route=/admin/parent-companies">← Retour à la liste</a>
    <h1 style="margin-top:16px;"><?= htmlspecialchars($parent['parent_name']) ?></h1>

    <div class="card card-parent-details">
      <dl class="details-grid">
        <div>
          <dt>Adresse</dt>
          <dd>
            <?php if ($parent['address'] || $parent['postal_code'] || $parent['city']): ?>
              <?= htmlspecialchars(trim(($parent['address'] ?? '') . ' ' . ($parent['postal_code'] ?? '') . ' ' . ($parent['city'] ?? ''))) ?>
            <?php else: ?>
              <span class="muted">Non renseignée</span>
            <?php endif; ?>
          </dd>
        </div>
        <div>
          <dt>Téléphone</dt>
          <dd><?= htmlspecialchars($parent['phone'] ?? '') ?: '<span class="muted">—</span>' ?></dd>
        </div>
        <div>
          <dt>Email</dt>
          <dd>
            <?php if (!empty($parent['email'])): ?>
              <a href="mailto:<?= htmlspecialchars($parent['email']) ?>"><?= htmlspecialchars($parent['email']) ?></a>
            <?php else: ?>
              <span class="muted">—</span>
            <?php endif; ?>
          </dd>
        </div>
        <div>
          <dt>Site web</dt>
          <dd>
            <?php if (!empty($parent['website'])): ?>
              <a href="<?= htmlspecialchars($parent['website']) ?>" target="_blank" rel="noopener">
                <?= htmlspecialchars($parent['website']) ?>
              </a>
            <?php else: ?>
              <span class="muted">—</span>
            <?php endif; ?>
          </dd>
        </div>
      </dl>
    </div>

    <?php if (!empty($parent['notes'])): ?>
      <div class="card notes-card">
        <h2>Notes</h2>
        <p><?= nl2br(htmlspecialchars((string)$parent['notes'])) ?></p>
      </div>
    <?php endif; ?>

    <div class="card card-companies-list">
      <h2 class="list-title">Entreprises rattachées (<?= count($companies) ?>)</h2>
      <?php if (!$companies): ?>
        <p class="hint">Aucune entreprise rattachée à cette maison mère.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table>
            <thead>
              <tr>
                <th>Nom</th>
                <th>Ville</th>
                <th>Typologie</th>
                <th>Contact</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($companies as $company): ?>
                <tr>
                  <td><?= htmlspecialchars($company['c_name']) ?></td>
                  <td><?= htmlspecialchars(trim(($company['c_postal_code'] ?? '') . ' ' . ($company['c_city'] ?? ''))) ?></td>
                  <td><?= htmlspecialchars($company['typo_name'] ?? '—') ?></td>
                  <td>
                    <?php if (!empty($company['c_phone'])): ?>
                      <div>📞 <?= htmlspecialchars($company['c_phone']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($company['c_email'])): ?>
                      <div>✉️ <a href="mailto:<?= htmlspecialchars($company['c_email']) ?>"><?= htmlspecialchars($company['c_email']) ?></a></div>
                    <?php endif; ?>
                    <?php if (empty($company['c_phone']) && empty($company['c_email'])): ?>
                      <span class="muted">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <?php include dirname(__DIR__, 3) . '/includes/footer.php'; ?>
</body>
</html>
