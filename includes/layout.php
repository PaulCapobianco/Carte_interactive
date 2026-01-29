<?php
// site_carte_interactive_Mroad_client/includes/layout.php
declare(strict_types=1);

/**
 * Layout commun à toutes les pages.
 *
 * Variables attendues (définies dans la vue) :
 * @var string $base
 * @var string $title
 * @var string $content
 *
 * Optionnelles :
 * @var array|string $styles
 * @var array|string $scripts
 * @var string       $bodyClass
 *
 * HERO :
 * @var bool   $noHero
 * @var string $heroTitle
 * @var string $heroImage
 * @var string $heroVariant
 *
 * Assets spécifiques (HTML brut) :
 * @var string $headExtra   Injecté dans <head> (ex: vendor CSS/JS Leaflet)
 */

$styles          = $styles ?? [];
$scripts         = $scripts ?? [];
$bodyClass       = $bodyClass ?? '';
$noHero          = $noHero ?? false;
$metaDescription = $metaDescription ?? "Carte interactive, annuaires et outils d’administration M'Road Experiences pour piloter votre parc d’entreprises.";

$heroTitle       = $heroTitle ?? ($title ?? '');
$heroImage       = $heroImage ?? 'fond2.webp';
$heroVariant     = $heroVariant ?? 'dark';

$headExtra       = $headExtra ?? '';

// sécurité : si style/script donné en string, on le caste en tableau
if (is_string($styles))  $styles  = [$styles];
if (is_string($scripts)) $scripts = [$scripts];

// helpers
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title><?= $h($title) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= $h($metaDescription) ?>">

  <!-- Styles globaux -->
  <link rel="stylesheet" href="<?= $h($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= $h($base) ?>/css/app.css">
  <link rel="stylesheet" href="<?= $h($base) ?>/css/footer.css">

  <link rel="icon" type="image/png" sizes="16x16" href="<?= $h($base) ?>/img/geobusiness-favicon/favicon-16x16.png">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= $h($base) ?>/img/geobusiness-favicon/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="512x512" href="<?= $h($base) ?>/img/geobusiness-favicon/favicon-512x512.png">
  <link rel="shortcut icon" href="<?= $h($base) ?>/img/geobusiness-favicon/favicon.ico">

  <!-- Styles spécifiques page -->
  <?php foreach ($styles as $css): ?>
    <?php if (!$css) continue; ?>
    <link rel="stylesheet" href="<?= $h($base) ?>/css/<?= $h($css) ?>">
  <?php endforeach; ?>

  <!-- Head extra (vendor, libs...) -->
  <?= $headExtra ?>
</head>

<body class="<?= $h($bodyClass) ?>">
  <?php include __DIR__ . '/header.php'; ?>

  <?php if (!$noHero): ?>
    <section class="hero hero--<?= $h($heroVariant) ?>" aria-label="Bannière">
  <div class="hero__bg"
           style="background-image:url('<?= $h($base) ?>/img/<?= $h($heroImage) ?>');">
      </div>
      <div class="hero__inner">
        <h1 class="hero__title"><?= $h($heroTitle) ?></h1>
      </div>
    </section>
  <?php endif; ?>

  <?= $content ?>

  <?php include __DIR__ . '/footer.php'; ?>

  <!-- Scripts spécifiques page -->
  <?php foreach ($scripts as $js): ?>
    <?php if (!$js) continue; ?>
    <script src="<?= $h($base) ?>/js/<?= $h($js) ?>"></script>
  <?php endforeach; ?>
</body>
</html>
