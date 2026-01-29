<?php
// site_carte_interactive_refacto/src/Views/Register.php
declare(strict_types=1);

/**
 * Vue d’inscription publique.
 *
 * @var string $base
 * @var string $logoPng
 * @var string $error
 * @var string $success
 * @var string $oldFirst
 * @var string $oldLast
 * @var string $oldEmail
 * @var string $csrfToken
 */
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Créer un compte</title>

  <link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-16x16.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="512x512" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-512x512.png">
  <link rel="shortcut icon" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon.ico">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/register.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body>
  <section class="hero" aria-label="Bannière">
    <div class="hero__inner">
      <h2 class="hero__title">Créer un compte</h2>
    </div>
  </section>

  <main class="main" aria-labelledby="title">
    <div class="card">
      <div class="brand">
        <img src="<?= htmlspecialchars($logoPng) ?>" alt="M'Road Experiences" width="360" height="180" decoding="async">
      </div>
      <h1 id="title">Inscription</h1>

      <?php if ($error): ?>
        <div class="alert alert--err" role="alert">
          <?= htmlspecialchars($error) ?>
        </div>
      <?php elseif ($success): ?>
        <div class="alert alert--ok" role="status" aria-live="polite">
          <?= htmlspecialchars($success) ?>
        </div>
      <?php endif; ?>

      <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <div style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden" aria-hidden="true">
          <label for="website">Votre site web</label>
          <input id="website" type="text" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="grid-2">
          <div>
            <label for="first_name">Prénom *</label>
            <input
              id="first_name"
              class="input"
              type="text"
              name="first_name"
              required
              maxlength="80"
              pattern="[\p{L}\p{M}'\- ]+"
              value="<?= htmlspecialchars($oldFirst) ?>"
              autocomplete="given-name"
              autofocus
            >
          </div>
          <div>
            <label for="last_name">Nom *</label>
            <input
              id="last_name"
              class="input"
              type="text"
              name="last_name"
              required
              maxlength="120"
              pattern="[\p{L}\p{M}'\- ]+"
              value="<?= htmlspecialchars($oldLast) ?>"
              autocomplete="family-name"
            >
          </div>
        </div>

        <label for="email">Email *</label>
        <input
          id="email"
          class="input"
          type="email"
          name="email"
          required
          maxlength="190"
          value="<?= htmlspecialchars($oldEmail) ?>"
          autocomplete="email"
        >

        <label for="password">Mot de passe *</label>
        <input
          id="password"
          class="input"
          type="password"
          name="password"
          required
          placeholder="12+ caractères, 1 maj, 1 min, 1 chiffre, 1 spécial"
          autocomplete="new-password"
        >

        <label for="password_confirm">Confirmer le mot de passe *</label>
        <input
          id="password_confirm"
          class="input"
          type="password"
          name="password_confirm"
          required
          autocomplete="new-password"
        >

        <button type="submit" class="btn" style="margin-top:14px;">
          Créer mon compte
        </button>

        <p class="hint">
          Déjà un compte ?
          <a class="link" href="<?= htmlspecialchars($base) ?>/index.php?route=/login">
            Se connecter
          </a>
        </p>
      </form>
    </div>
  </main>

  <?php
  include \dirname(__DIR__, 2) . '/includes/footer.php';
  ?>
</body>
</html>
