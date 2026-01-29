<?php
declare(strict_types=1);

/**
 * Page "Mon profil".
 *
 * Variables fournies par le contrôleur :
 * @var string $base
 * @var array  $me
 * @var string $error
 * @var string $ok
 * @var string $flashInfo
 * @var string $prefillFirst
 * @var string $prefillLast
 * @var string $csrfToken
 */

$title     = 'Mon profil';
$heroTitle = 'Mon profil';
$styles    = ['profile.css'];
$bodyClass = 'page-profile';

ob_start();
?>
<main class="page">
  <section class="card">
    <?php if ($flashInfo): ?>
      <div class="alert alert-info"><?= htmlspecialchars($flashInfo) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-err"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($ok): ?>
      <div class="alert alert-ok"><?= htmlspecialchars($ok) ?></div>
    <?php endif; ?>

    <?php if (!empty($me['u_new_email'])): ?>
      <div class="card card-pending">
        <div class="card-pending__text">
          <strong>Vérification en attente :</strong>
          Votre nouvelle adresse <code><?= htmlspecialchars($me['u_new_email']) ?></code>
          doit être confirmée via le lien envoyé par email.
        </div>
        <form method="post" action="<?= htmlspecialchars($base) ?>/index.php?route=/resend-email-change" style="margin:0">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
          <button type="submit" class="btn">Renvoyer l’email de confirmation</button>
        </form>
      </div>
    <?php endif; ?>

    <div class="profile-grid">
      <div class="card card-section">
        <h2 class="card__title">Informations de compte</h2>
        <form method="post" class="form-section">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
          <input type="hidden" name="action" value="update_profile">

          <div class="full">
            <label>Nom affiché</label>
            <div class="readonly-field">
              <?= htmlspecialchars($me['u_name'] ?? ($_SESSION['user']['name'] ?? '')) ?>
            </div>
            <small class="muted">Contactez un administrateur pour modifier ce nom.</small>
          </div>

          <div class="full">
            <label for="email">Email (actuel ou nouveau)</label>
            <input
              class="ci-input"
              id="email"
              name="email"
              type="email"
              required
              placeholder="prenom.nom@example.com"
              value="<?= htmlspecialchars($_POST['email'] ?? ($me['u_email'] ?? ($_SESSION['user']['email'] ?? ''))) ?>"
            >
          </div>

          <div class="full" style="margin-top:6px">
            <button type="submit" class="btn">Enregistrer</button>
          </div>
        </form>
      </div>

      <div class="card card-section">
        <h2 class="card__title">Changer mon mot de passe</h2>
        <form method="post" class="form-section">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
          <input type="hidden" name="action" value="update_password">
          <input
            type="text"
            name="username"
            autocomplete="username"
            value="<?= htmlspecialchars($me['u_email'] ?? ($_SESSION['user']['email'] ?? '')) ?>"
            aria-hidden="true"
            tabindex="-1"
            style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden; border:0; padding:0;"
          >

          <label for="current">Mot de passe actuel</label>
          <div class="profile-password-field">
            <input
              class="ci-input"
              id="current"
              name="current"
              type="password"
              required
              autocomplete="current-password"
              placeholder="Entrez votre mot de passe actuel"
            >
            <button
              type="button"
              class="btn-small"
              data-toggle-password="current"
            >
              Afficher
            </button>
          </div>

          <label for="new1">Nouveau mot de passe (≥ 12 caractères)</label>
          <div class="profile-password-field">
            <input
              class="ci-input"
              id="new1"
              name="new1"
              type="password"
              required
              autocomplete="new-password"
              placeholder="Choisissez un nouveau mot de passe"
            >
            <button
              type="button"
              class="btn-small"
              data-toggle-password="new1"
            >
              Afficher
            </button>
          </div>

          <label for="new2">Confirmer le nouveau mot de passe</label>
          <div class="profile-password-field">
            <input
              class="ci-input"
              id="new2"
              name="new2"
              type="password"
              required
              autocomplete="new-password"
              placeholder="Retapez le nouveau mot de passe"
            >
            <button
              type="button"
              class="btn-small"
              data-toggle-password="new2"
            >
              Afficher
            </button>
          </div>

          <div class="form-actions" style="margin-top:6px">
            <button type="submit" class="btn">Mettre à jour</button>
          </div>
        </form>
      </div>
    </div>
  </section>

  <script>
    document.addEventListener('click', function (event) {
      const toggle = event.target.closest('[data-toggle-password]');
      if (!toggle) return;

      const targetId = toggle.getAttribute('data-toggle-password');
      if (!targetId) return;

      const input = document.getElementById(targetId);
      if (!input) return;

      const isPassword = input.getAttribute('type') === 'password';
      input.setAttribute('type', isPassword ? 'text' : 'password');
      toggle.textContent = isPassword ? 'Masquer' : 'Afficher';
    });
  </script>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 2) . '/includes/layout.php';
