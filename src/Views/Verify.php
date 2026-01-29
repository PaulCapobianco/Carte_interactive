<?php
// site_carte_interactive_refacto/src/Views/Verify.php
declare(strict_types=1);

/**
 * Vue générique pour l’affichage du résultat d’un lien de vérification
 * (validation d’inscription, changement d’email, lien expiré, etc.).
 *
 * Cette page sert de "landing" après clic sur un lien sécurisé envoyé par email :
 * - le contrôleur construit un message adapté au contexte (succès, token expiré, déjà utilisé…)
 * - la vue se contente d’afficher ce message dans un gabarit cohérent avec les écrans d’auth
 *   (bannière, carte centrale, lien de retour).
 *
 * Variables fournies par le contrôleur :
 * @var string $base        Base URL publique (ex. "/.../public")
 * @var string $logoPng     URL du logo M'Road
 * @var string $title       Titre de la page et du panneau
 * @var string $msg         Message principal à afficher (succès / erreur / info)
 * @var string $who         Nom d’affichage de l’utilisateur, si connu
 * @var string $returnLink  URL de redirection après lecture du message
 */
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= htmlspecialchars($title) ?></title>

  <link rel="icon" type="image/png" sizes="16x16" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-16x16.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="512x512" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon-512x512.png">
  <link rel="shortcut icon" href="<?= htmlspecialchars($base) ?>/img/geobusiness-favicon/favicon.ico">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/verify.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body>
  <section class="hero" aria-label="Bannière">
    <div class="hero__inner">
      <h2 class="hero__title"><?= htmlspecialchars($title) ?></h2>
    </div>
  </section>

  <main class="main">
    <div class="card">
      <div class="brand">
        <img src="<?= htmlspecialchars($logoPng) ?>" alt="M'Road Experiences" width="360" height="180" decoding="async">
      </div>

      <h1>
        <?php if ($who !== ''): ?>
          Merci <?= htmlspecialchars($who) ?> !
        <?php else: ?>
          <?= htmlspecialchars($title) ?>
        <?php endif; ?>
      </h1>

      <p class="card__msg">
        <?= htmlspecialchars($msg) ?>
      </p>

      <p>
        <a class="link" href="<?= htmlspecialchars($returnLink) ?>">👉 Continuer</a>
      </p>
    </div>
  </main>

  <?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
</body>
</html>
