<?php
// site_carte_interactive_refacto/src/Views/Admin/Users.php
declare(strict_types=1);

/**
 * Vue d’administration des comptes utilisateurs.
 *
 * @var string $base
 * @var array  $users
 * @var array  $roles
 * @var string $error
 * @var string $csrfToken
 */

// Query string helpers for feedback display.
$roleChanged = !empty($_GET['role_changed']);
$deleted     = !empty($_GET['deleted']);
$created     = !empty($_GET['created']);
$nameUpdated = !empty($_GET['name_updated']);
$mailStatus  = $_GET['mail'] ?? '';

// ID utilisateur en session (anti auto-suppression / raréfaction).
$currentUserId = isset($_SESSION['user']['id']) && is_scalar($_SESSION['user']['id'])
    ? (int)$_SESSION['user']['id']
    : 0;
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Admin • Utilisateurs</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/users.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body class="page-admin-users">
  <?php include dirname(__DIR__, 3) . '/includes/header.php'; ?>

  <section class="hero" aria-label="Bannière utilisateurs">
    <div class="hero__inner">
      <h2 class="hero__title">Gestion des utilisateurs</h2>
    </div>
  </section>

  <main class="main">
    <div class="card card-users">
      <div class="card-inner">
        <h1>Utilisateurs</h1>

        <!-- Messages de succès -->
        <?php if ($roleChanged): ?>
          <div class="alert ok">Rôle modifié avec succès.</div>
        <?php endif; ?>

        <?php if ($deleted): ?>
          <div class="alert ok">Utilisateur supprimé avec succès.</div>
        <?php endif; ?>

        <?php if ($created): ?>
          <div class="alert ok">
            Utilisateur créé. Mot de passe initial enregistré, changement obligatoire au premier login.
          </div>
        <?php endif; ?>

        <?php if ($nameUpdated): ?>
          <div class="alert ok">
            Nom mis à jour avec succès.
          </div>
        <?php endif; ?>

        <!-- Message d’erreur éventuel -->
        <?php if (!empty($error)): ?>
          <div class="alert err"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Bloc création utilisateur -->
        <div class="user-create">
          <h2>Créer un utilisateur</h2>
          <form method="post" action="<?= htmlspecialchars($base) ?>/index.php?route=/admin/users" class="create-user-form">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="create_user">

            <div class="user-main-fields">
              <label>Nom complet
                <input type="text" name="name" required placeholder="Prénom et Nom">
              </label>

              <label>Email
                <input type="email" name="email" required placeholder="email@exemple.com">
              </label>

              <label>Rôle
                <select name="role" required>
                  <?php foreach ($roles as $roleName): ?>
                    <option
                      value="<?= htmlspecialchars($roleName) ?>"
                      <?= $roleName === 'viewer' ? 'selected' : '' ?>
                    >
                      <?= htmlspecialchars($roleName) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
            </div>

            <div class="password-row">
              <label>Mot de passe initial
                <div class="field-with-action">
                  <input
                    id="user-password"
                    type="password"
                    name="password"
                    required
                    placeholder="Mot de passe provisoire (12+ car.)"
                  >
                  <button type="button" class="btn-small" data-toggle-password="user-password">Afficher</button>
                </div>
              </label>

              <label>Confirmation mot de passe
                <div class="field-with-action">
                  <input
                    id="user-password-confirm"
                    type="password"
                    name="password_confirm"
                    required
                    placeholder="Confirmez le mot de passe"
                  >
                  <button type="button" class="btn-small" data-toggle-password="user-password-confirm">Afficher</button>
                </div>
              </label>

              <button type="submit" class="btn-create">Créer l’utilisateur</button>
            </div>
          </form>
        </div>

        <!-- Tableau utilisateurs -->
        <div class="table-wrap table-responsive">
          <?php if (!$users): ?>
            <p class="muted">Aucun utilisateur.</p>
          <?php else: ?>
            <table>
              <thead>
                <tr>
                  <th>Nom</th>
                  <th>Email</th>
                  <th>Rôle</th>
                  <th>Vérifié</th>
                  <th>Changer le rôle</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($users as $u): ?>
                  <?php
                    $rawName    = trim((string)($u['u_name'] ?? ''));
                    $parts      = $rawName !== '' ? preg_split('/\s+/u', $rawName, 2) : [];
                    $firstName  = $parts[0] ?? '';
                    $lastName   = $parts[1] ?? '';
                    $nameFormId = 'name-form-' . (int)$u['u_id'];
                  ?>
                  <tr>
                    <!-- Nom -->
                    <td class="breakable" data-label="Nom">
                      <div class="name-display">
                        <span class="user-name"><?= htmlspecialchars((string)$u['u_name']) ?></span>
                        <button
                          type="button"
                          class="btn-link"
                          data-name-toggle="<?= htmlspecialchars($nameFormId) ?>"
                          aria-expanded="false"
                        >
                          Modifier
                        </button>
                      </div>

                      <div class="name-edit" id="<?= htmlspecialchars($nameFormId) ?>" hidden>
                        <form method="post" action="<?= htmlspecialchars($base) ?>/index.php?route=/admin/users">
                          <label>Prénom
                            <input type="text" name="first_name" value="<?= htmlspecialchars($firstName) ?>" required>
                          </label>
                          <label>Nom
                            <input type="text" name="last_name" value="<?= htmlspecialchars($lastName) ?>">
                          </label>
                          <div class="name-edit-actions">
                            <input type="hidden" name="action" value="update_name">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="user_id" value="<?= (int)$u['u_id'] ?>">
                            <button type="submit">Enregistrer</button>
                            <button
                              type="button"
                              class="btn-ghost"
                              data-name-toggle="<?= htmlspecialchars($nameFormId) ?>"
                              aria-expanded="true"
                            >
                              Annuler
                            </button>
                          </div>
                        </form>
                      </div>
                    </td>

                    <!-- Email -->
                    <td class="breakable" data-label="Email">
                      <?= htmlspecialchars((string)$u['u_email']) ?>
                    </td>

                    <!-- Rôle affiché -->
                    <td class="breakable" data-label="Rôle">
                      <?= htmlspecialchars((string)$u['role']) ?>
                    </td>

                    <!-- Vérifié -->
                    <td data-label="Vérifié">
                      <?php if (!empty($u['email_verified_at'])): ?>
                        <span class="badge badge-ok">Oui</span>
                      <?php else: ?>
                        <span class="badge badge-warn">Non</span>
                      <?php endif; ?>
                    </td>

                    <!-- Changer le rôle -->
                    <td data-label="Changer le rôle">
                      <?php if ((int)$u['u_id'] !== $currentUserId): ?>
                        <form
                          method="post"
                          action="<?= htmlspecialchars($base) ?>/index.php?route=/admin/users"
                          class="role-form"
                        >
                          <select name="new_role">
                            <?php foreach ($roles as $roleName): ?>
                              <option
                                value="<?= htmlspecialchars($roleName) ?>"
                                <?= $roleName === $u['role'] ? 'selected' : '' ?>
                              >
                                <?= htmlspecialchars($roleName) ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                          <input type="hidden" name="user_id" value="<?= (int)$u['u_id'] ?>">
                          <input type="hidden" name="action" value="change_role">
                          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                          <button type="submit">OK</button>
                        </form>
                      <?php else: ?>
                        <em class="muted">— (vous)</em>
                      <?php endif; ?>
                    </td>

                    <!-- Action (suppression) -->
                    <td data-label="Action">
                      <div class="cell-actions">
                        <?php if ((int)$u['u_id'] !== $currentUserId): ?>
                          <form
                            method="post"
                            action="<?= htmlspecialchars($base) ?>/index.php?route=/admin/users"
                            class="delete-user-form"
                          >
                            <input type="hidden" name="user_id" value="<?= (int)$u['u_id'] ?>">
                            <input type="hidden" name="action" value="delete_user">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">

                            <button
                              type="submit"
                              class="btn-danger"
                              data-admin-user-delete
                              aria-label="Supprimer l’utilisateur <?= htmlspecialchars((string)$u['u_name']) ?>"
                            >
                              <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path fill="currentColor" d="M9 3h6a1 1 0 0 1 1 1v1h4a1 1 0 1 1 0 2h-1v12a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3V7H4a1 1 0 1 1 0-2h4V4a1 1 0 0 1 1-1Zm1 2h4v0H10ZM7 7v12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V7H7Zm3 3a1 1 0 0 1 1 1v6a1 1 0 1 1-2 0v-6a1 1 0 0 1 1-1Zm4 0a1 1 0 0 1 1 1v6a1 1 0 1 1-2 0v-6a1 1 0 0 1 1-1Z"/>
                              </svg>
                              <span>Supprimer</span>
                            </button>
                          </form>
                        <?php else: ?>
                          <em class="muted">—</em>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </main>

  <?php include dirname(__DIR__, 3) . '/includes/footer.php'; ?>

  <script>
    document.addEventListener('click', function (event) {
      const toggle = event.target.closest('[data-name-toggle]');
      if (toggle) {
        const targetId = toggle.getAttribute('data-name-toggle');
        if (targetId) {
          const target = document.getElementById(targetId);
          if (target) {
            const isHidden = target.hasAttribute('hidden');
            if (isHidden) {
              target.removeAttribute('hidden');
              toggle.setAttribute('aria-expanded', 'true');
            } else {
              target.setAttribute('hidden', '');
              toggle.setAttribute('aria-expanded', 'false');
            }
            event.preventDefault();
            return;
          }
        }
      }

      const pwToggle = event.target.closest('[data-toggle-password]');
      if (pwToggle) {
        const targetId = pwToggle.getAttribute('data-toggle-password');
        if (targetId) {
          const input = document.getElementById(targetId);
          if (input) {
            const type = input.getAttribute('type');
            if (type === 'password') {
              input.setAttribute('type', 'text');
              pwToggle.textContent = 'Masquer';
            } else {
              input.setAttribute('type', 'password');
              pwToggle.textContent = 'Afficher';
            }
          }
        }
      }
    });
  </script>
</body>
</html>
