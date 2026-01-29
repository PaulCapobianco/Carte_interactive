<?php
// site_carte_interactive_refacto/includes/header.php
declare(strict_types=1);

/**
 * Calcul de la base URL pour s'adapter à un déploiement
 * avec ou sans sous-répertoire /public.
 *
 * Exemple de cas pris en charge :
 *  - Projet installé directement dans le DocumentRoot : SCRIPT_NAME = "/index.php"
 *    → $base = "" (les assets sont servis à la racine).
 *  - Projet dans un sous-dossier avec /public : SCRIPT_NAME = "/site_carte_interactive_refacto/public/index.php"
 *    → $base = "/site_carte_interactive_refacto/public".
 *
 * Toute la navigation (liens, <link>, <script>, etc.) s'appuie ensuite sur $base.
 */
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$needle = '/public/';
$pos    = strpos($script, $needle);
$base   = ($pos !== false)
  ? substr($script, 0, $pos + strlen('/public')) // ex: "/site_carte_interactive_refacto/public"
  : '';                                          // ex: docroot = /public -> ""

/** URLs publiques basées sur le routeur frontal */
// Toutes les routes passent par index.php, qui joue le rôle de front controller.
// On compose ici les URL "canonique" pour les vues publiques.
$homeUrl      = $base . '/index.php?route=/home';
$directoryUrl = $base . '/index.php?route=/directory';
$loginUrl     = $base . '/index.php?route=/login';
$logoutUrl    = $base . '/index.php?route=/logout';
$profileUrl   = $base . '/index.php?route=/profile';

/** URLs de l’espace d’administration */
// Les routes admin réutilisent le même front controller, avec un préfixe /admin
// dans la query "route". On centralise les URLs ici pour éviter les duplications
// dans les vues ou les contrôleurs.
$adminCompaniesUrl    = $base . '/index.php?route=/admin/companies';
$adminUsersUrl        = $base . '/index.php?route=/admin/users';
$adminTypologiesUrl      = $base . '/index.php?route=/admin/typologies';
$adminParentCompaniesUrl = $base . '/index.php?route=/admin/parent-companies';
$adminActivityRoleUrl = $base . '/index.php?route=/admin/activity-role';
$adminSessionLogsUrl  = $base . '/index.php?route=/admin/session-logs';
$adminDataTransfersUrl = $base . '/index.php?route=/admin/data-transfers';
$adminMessagesUrl     = $base . '/index.php?route=/admin/messages';
$userMessagesUrl      = $base . '/index.php?route=/messages';

/** Informations de session utilisateur (si authentifié) */
// Le contrôleur d'authentification stocke les infos dans $_SESSION['user'].
// On vérifie ici que c'est bien un tableau avant de le consommer.
$isLogged = isset($_SESSION['user']) && is_array($_SESSION['user']);
$userRole = $isLogged ? (string)($_SESSION['user']['role'] ?? '') : '';
// Rôle admin comparé de façon insensible à la casse
// (permet de tolérer "Admin", "ADMIN", etc.).
$isAdmin  = $userRole !== '' && mb_strtolower($userRole, 'UTF-8') === 'admin';

// Nom affiché dans le menu utilisateur. On essaye plusieurs clés possibles
// pour rester compatible avec d'éventuels anciens schémas de session.
$currentUserId = 0;
if ($isLogged) {
  $currentUserId = isset($_SESSION['user']['id']) && is_scalar($_SESSION['user']['id'])
    ? (int)$_SESSION['user']['id']
    : 0;
  if ($currentUserId > 0) {
    try {
      $stmt = db()->prepare("SELECT u_name FROM users WHERE u_id = :id LIMIT 1");
      $stmt->execute([':id' => $currentUserId]);
      $fresh = trim((string)$stmt->fetchColumn());
      if ($fresh !== '') {
        $_SESSION['user']['name']   = $fresh;
        $_SESSION['user']['u_name'] = $fresh;
      }
    } catch (\Throwable) {
      // Si la base est indisponible, on conserve le nom déjà présent en session.
    }
  }
}
$userName = $isLogged
  ? (string)($_SESSION['user']['name'] ?? $_SESSION['user']['u_name'] ?? 'Utilisateur')
  : 'Utilisateur';

// Initiale utilisée pour l'avatar rond dans le header.
// On prend le premier caractère Unicode, puis on le met en majuscule.
$initial = mb_strtoupper(mb_substr($userName, 0, 1, 'UTF-8'), 'UTF-8');

$unreadMessageCount = 0;
if ($isLogged && $currentUserId > 0) {
  try {
    $stmt = db()->prepare("
    SELECT COUNT(*) FROM admin_messages
    WHERE sender_id = :id
      AND viewer_read = 0
      AND status != 'archived'
    ");
    $stmt->execute([':id' => $currentUserId]);
    $unreadMessageCount = (int)$stmt->fetchColumn();
  } catch (\Throwable $e) {
    $unreadMessageCount = 0;
  }
}
$adminUnreadCount = 0;
if ($isAdmin) {
  try {
    $stmt = db()->query("SELECT COUNT(*) FROM admin_messages WHERE status = 'new'");
    $adminUnreadCount = (int)$stmt->fetchColumn();
  } catch (\Throwable $e) {
    $adminUnreadCount = 0;
  }
}
?>

<link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/header.css">

<header class="ci-header" style="
  --brand-red:#EE283B; --brand-black:#E6E7E8; --brand-gray:#E6E7E8; --white:#fff;
  --ink:#231F20; --ink-muted:#4b5563; --hover-bg:rgba(0,0,0,.08); --ring:rgba(0,0,0,.12);
  --safe-l: env(safe-area-inset-left, 0px);
  --safe-r: env(safe-area-inset-right, 0px);
  --safe-t: env(safe-area-inset-top, 0px);
">
  <div class="ci-header__inner">
    <!-- Logo / lien vers l’accueil
         Le logo renvoie toujours vers la route /home (page d'accueil applicative),
         et non vers la racine technique du serveur. -->
    <a class="ci-header__brand" href="<?= htmlspecialchars($homeUrl) ?>" aria-label="Accueil">
      <picture class="ci-header__logo-picture">
        <source srcset="<?= htmlspecialchars($base) ?>/img/logo-mroad.webp" type="image/webp">
        <img
          class="ci-header__logo"
          src="<?= htmlspecialchars($base) ?>/img/logo.png"
          alt="M'Road Experiences"
          width="280"
          height="126"
          loading="eager"
        >
      </picture>
    </a>

    <div class="ci-nav-area">
      <nav class="ci-nav" aria-label="Navigation principale" id="ci-nav">
        <a class="ci-nav__link" href="<?= htmlspecialchars($homeUrl) ?>">Accueil</a>
        <details class="ci-dd ci-nav__dd" id="dd-directory">
          <summary class="ci-dd__toggle ci-nav__link">Annuaire</summary>
          <div class="ci-dd__menu">
            <a href="<?= htmlspecialchars($directoryUrl) ?>" class="ci-dd__item">Entreprises</a>
            <a href="<?= htmlspecialchars($base) ?>/index.php?route=/parent-directory" class="ci-dd__item">Maisons mères</a>
          </div>
        </details>
        <?php if ($isAdmin): ?>
          <details class="ci-dd ci-nav__dd" id="dd-admin">
            <summary class="ci-dd__toggle ci-nav__link">
              Admin
              <?php if ($adminUnreadCount > 0): ?>
                <span class="ci-admin-badge"><?= $adminUnreadCount ?></span>
              <?php endif; ?>
            </summary>
            <div class="ci-dd__menu">
              <a href="<?= htmlspecialchars($adminCompaniesUrl) ?>"    class="ci-dd__item">Entreprises</a>
              <a href="<?= htmlspecialchars($adminParentCompaniesUrl) ?>" class="ci-dd__item">Maisons mères</a>
              <a href="<?= htmlspecialchars($adminTypologiesUrl) ?>"      class="ci-dd__item">Typologies</a>
              <a href="<?= htmlspecialchars($adminUsersUrl) ?>"        class="ci-dd__item">Utilisateurs</a>
              <a href="<?= htmlspecialchars($adminActivityRoleUrl) ?>" class="ci-dd__item">Journal des changements de rôle</a>
              <a href="<?= htmlspecialchars($adminSessionLogsUrl) ?>"  class="ci-dd__item">Journal des sessions</a>
              <a href="<?= htmlspecialchars($adminDataTransfersUrl) ?>" class="ci-dd__item">Transferts de données</a>
              <a href="<?= htmlspecialchars($adminMessagesUrl) ?>"     class="ci-dd__item">Messagerie</a>
            </div>
          </details>
        <?php endif; ?>
      </nav>

      <div class="ci-user-group">
        <button
          class="ci-mobile-hamburger"
          type="button"
          aria-label="Afficher la navigation"
          aria-controls="ci-nav"
          aria-expanded="false"
        >
          <span></span>
          <span></span>
          <span></span>
        </button>
        <!-- Menu utilisateur (profil / déconnexion ou lien de connexion)
             - Si l'utilisateur est connecté : menu déroulant avec avatar + nom,
               liens vers le profil et la déconnexion.
             - Sinon : simple lien "Se connecter". -->
        <div class="ci-user">
      <?php if ($isLogged): ?>
        <details class="ci-dd ci-user__dd" id="dd-user">
          <summary
            class="ci-dd__toggle ci-user__btn"
            aria-label="Menu utilisateur"
            title="<?= htmlspecialchars($userName) ?>"
          >
            <span class="ci-user__avatar">
              <?= htmlspecialchars($initial) ?>
            </span>
            <span class="ci-user__name">
              <?= htmlspecialchars($userName) ?>
              <?php if ($unreadMessageCount > 0): ?>
                <span class="ci-user__badge">
                  <?= $unreadMessageCount ?>
                </span>
              <?php endif; ?>
            </span>
          </summary>
          <div class="ci-dd__menu ci-user__menu">
            <a href="<?= htmlspecialchars($profileUrl) ?>" class="ci-dd__item">
              Modifier mon profil
            </a>
            <a href="<?= htmlspecialchars($userMessagesUrl) ?>" class="ci-dd__item">
              Messagerie
            </a>
            <a href="<?= htmlspecialchars($logoutUrl) ?>" class="ci-dd__item">
              Se déconnecter
            </a>
          </div>
        </details>
      <?php else: ?>
        <a class="ci-user__login" href="<?= htmlspecialchars($loginUrl) ?>">
          Se connecter
        </a>
      <?php endif; ?>
      </div>
    </div>
  </div>
</header>
