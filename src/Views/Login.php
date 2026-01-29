<?php
// site_carte_interactive_refacto/src/Views/Login.php
declare(strict_types=1);

/**
 * Vue de connexion :
 * - affiche les messages d’info/erreur éventuels
 * - propose le formulaire email + mot de passe
 * - renvoie vers /forgot et /register si besoin
 *
 * Variables fournies par le contrôleur :
 * @var string $base       Base URL publique (ex. "/.../public")
 * @var string $logoPng    Chemin du logo pour l’en-tête de la carte
 * @var string $flashInfo  Message d’information (connexion, reset, logout…)
 * @var string $error      Message d’erreur de login éventuel
 * @var string $csrfToken  Jeton CSRF pour le formulaire
 * @var string $oldEmail   Email pré-rempli en cas d’erreur
 */
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Connexion</title>

  <link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-16x16.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="512x512" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-512x512.png">
  <link rel="shortcut icon" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon.ico">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/login.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body>
  <section class="hero" aria-label="Bannière">
    <div class="hero__inner">
      <h2 class="hero__title">Bienvenue</h2>
    </div>
  </section>

  <main class="main" aria-labelledby="title">
    <div class="card">
      <div class="brand">
        <img src="<?= htmlspecialchars($logoPng) ?>" alt="M'Road Experiences" width="360" height="180" decoding="async">
      </div>
      <h1 id="title">Connexion</h1>

      <?php if ($flashInfo): ?>
        <div class="alert alert--ok" role="status" aria-live="polite">
          <?= htmlspecialchars($flashInfo) ?>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert--err" role="alert">
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input
          type="text"
          name="username"
          autocomplete="username"
          value="<?= htmlspecialchars($oldEmail) ?>"
          aria-hidden="true"
          tabindex="-1"
          style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden; border:0; padding:0;"
        >

        <label for="email">Email</label>
        <input
          id="email"
          class="input"
          type="email"
          name="email"
          required
          value="<?= htmlspecialchars($oldEmail) ?>"
          autocomplete="username"
          inputmode="email"
          enterkeyhint="next"
          autofocus
        >

        <label for="password" class="mt-12">Mot de passe</label>
        <div class="pwd-wrap">
          <input
            id="password"
            class="input"
            type="password"
            name="password"
            required
            autocomplete="current-password"
            enterkeyhint="go"
          >
          <button
            type="button"
            class="pwd-toggle"
            id="togglePwd"
            aria-controls="password"
            aria-pressed="false"
          >
            Afficher
          </button>
        </div>

        <div class="actions">
          <span></span>
          <a class="link" href="<?= htmlspecialchars($base) ?>/index.php?route=/forgot">
            Mot de passe oublié ?
          </a>
        </div>

        <button type="submit" class="btn mt-12">Se connecter</button>

        <p class="meta" style="text-align:center; color:#6b7280;">
          La création de compte est réservée aux administrateurs. Contactez votre référent si besoin.
        </p>
      </form>
    </div>
  </main>

  <?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
</body>
</html>
