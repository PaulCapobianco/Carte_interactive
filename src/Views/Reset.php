<?php
// site_carte_interactive_refacto/src/Views/Reset.php
declare(strict_types=1);

/**
 * Formulaire de définition / réinitialisation de mot de passe.
 *
 * @var string $base
 * @var string $logoPng
 * @var string $userName
 * @var string $error
 * @var string $csrfToken
 * @var bool   $isFirst
 */

$nonce = function_exists('csp_nonce') ? csp_nonce() : '';
$isFirst = $isFirst ?? false;
$token = $token ?? '';
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title><?= $isFirst ? 'Définir votre mot de passe' : 'Nouveau mot de passe' ?></title>

  <link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-16x16.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="512x512" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-512x512.png">
  <link rel="shortcut icon" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon.ico">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/reset.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body>
  <section class="hero" role="img" aria-label="Bannière">
    <div class="hero__inner">
      <h2 class="hero__title"><?= $isFirst ? 'Définir votre mot de passe' : 'Nouveau mot de passe' ?></h2>
    </div>
  </section>

  <main class="main" role="main" aria-labelledby="title">
    <div class="card">
      <div class="brand">
        <img src="<?= htmlspecialchars($logoPng) ?>" alt="M'Road Experiences" width="360" height="180" decoding="async">
      </div>
      <h1 id="title"><?= $isFirst ? 'Définir votre mot de passe' : 'Réinitialiser votre mot de passe' ?></h1>

      <?php if (!empty($userName)): ?>
        <p class="meta">Compte : <?= htmlspecialchars($userName) ?></p>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert--err" role="alert">
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
        <?php if ($isFirst): ?>
          <input type="hidden" name="first" value="1">
        <?php endif; ?>

        <label for="new1">Nouveau mot de passe</label>
        <div class="pwd-wrap">
          <input
            id="new1"
            class="input"
            type="password"
            name="new1"
            required
            placeholder="12+ caractères, 1 maj, 1 min, 1 chiffre, 1 spécial"
            autocomplete="new-password"
            autofocus
          >
          <button
            type="button"
            class="pwd-toggle"
            data-target="new1"
            aria-pressed="false"
          >
            Afficher
          </button>
        </div>

        <label for="new2">Confirmer le mot de passe</label>
        <div class="pwd-wrap">
          <input
            id="new2"
            class="input"
            type="password"
            name="new2"
            required
            autocomplete="new-password"
          >
          <button
            type="button"
            class="pwd-toggle"
            data-target="new2"
            aria-pressed="false"
          >
            Afficher
          </button>
        </div>

        <button type="submit" class="btn" style="margin-top:12px">
          Mettre à jour
        </button>

        <p class="meta">
          <a class="link" href="<?= htmlspecialchars($base) ?>/index.php?route=/login">
            Retour à la connexion
          </a>
        </p>
      </form>
    </div>
  </main>

  <?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>

  <script nonce="<?= htmlspecialchars($nonce) ?>">
    (function () {
      const toggles = document.querySelectorAll('.pwd-toggle');
      if (!toggles.length) return;

      toggles.forEach(function (btn) {
        btn.addEventListener('click', function () {
          const targetId = btn.getAttribute('data-target');
          if (!targetId) return;

          const input = document.getElementById(targetId);
          if (!input) return;

          const isHidden = input.type === 'password';
          input.type = isHidden ? 'text' : 'password';
          btn.textContent = isHidden ? 'Masquer' : 'Afficher';
          btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        });
      });
    })();
  </script>
</body>
</html>
