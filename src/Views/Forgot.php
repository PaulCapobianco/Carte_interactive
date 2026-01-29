<?php
// site_carte_interactive_refacto/src/Views/Forgot.php
declare(strict_types=1);

/**
 * Vue "Mot de passe oublié".
 * Affiche le formulaire d’envoi de lien de réinitialisation de mot de passe,
 * avec un bandeau visuel dédié (sans passer par le header principal).
 *
 * Variables fournies par le contrôleur :
 * @var string $base       Base URL pour les assets et les liens internes
 * @var string $ok         Message de succès (si le mail a été envoyé / accepté)
 * @var string $error      Message d’erreur éventuel
 * @var string $logoPng    Logo M'Road pour la carte centrale
 * @var string $bannerImg  Image de fond utilisée pour la bannière
 * @var string $csrfToken  Jeton CSRF pour sécuriser le POST
 *
 * Note : contrairement aux autres vues, on n’inclut pas ici le header principal
 * pour garder une page plus "focus" sur la récupération de mot de passe.
 */
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Mot de passe oublié</title>

  <link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-16x16.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="512x512" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-512x512.png">
  <link rel="shortcut icon" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon.ico">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/forgot.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body>
  <section
    class="hero"
    aria-labelledby="hero-title"
    style="
      background-image:
        linear-gradient(180deg, rgba(2,6,23,.55), rgba(2,6,23,.35)),
        url('<?= htmlspecialchars($bannerImg) ?>');
    "
  >
    <div class="hero__inner">
      <h2 id="hero-title" class="hero__title">Réinitialiser le mot de passe</h2>
    </div>
  </section>

  <main class="main" aria-labelledby="title">
    <div class="card">
      <div class="brand">
        <img src="<?= htmlspecialchars($logoPng) ?>" alt="M'Road Experiences" width="360" height="180" decoding="async">
      </div>
      <h1 id="title">Mot de passe oublié</h1>

      <?php if ($error): ?>
        <div class="alert alert--err" role="alert">
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <?php if ($ok): ?>
        <div class="alert alert--ok" role="status" aria-live="polite">
          <?= htmlspecialchars($ok) ?>
        </div>
      <?php endif; ?>

      <form method="post" novalidate>
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">

        <label for="email">Email</label>
        <input
          id="email"
          class="input"
          type="email"
          name="email"
          required
          autocomplete="email"
          autofocus
        >

        <button type="submit" class="btn" style="margin-top:12px">
          Envoyer le lien de réinitialisation
        </button>

        <p class="meta">
          <a class="link" href="<?= htmlspecialchars($base) ?>/index.php?route=/login">
            Retour à la connexion
          </a>
        </p>
      </form>
    </div>
  </main>

  <?php include \dirname(__DIR__, 2) . '/includes/footer.php'; ?>
</body>
</html>
