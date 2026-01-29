<?php
// site_carte_interactive_refacto/src/Views/Admin/CompanyEdit.php
declare(strict_types=1);

/**
 * Vue d’édition d’une entreprise en administration.
 *
 * Rôle de cette vue :
 * - afficher un formulaire complet d’édition des données d’une entreprise (table companies) ;
 * - proposer l’édition des contacts associés à cette entreprise ;
 * - afficher les messages de succès / erreur remontés par le contrôleur ;
 * - gérer la soumission vers /admin/companies&edit={id} avec l’action "update_company".
 *
 * Variables fournies par le contrôleur :
 * @var string $base           Base publique pour les assets et les routes front controller
 * @var array  $company        Données de l’entreprise (ligne de la table companies)
 * @var array  $typologies        Liste des typologies (typo_id, typo_name) pour le <select>
 * @var array  $contacts       Liste des contacts associés (optionnel, peut être omis)
 * @var string $error          Message d’erreur éventuel
 * @var string $ok             Message de succès éventuel
 * @var string $csrfToken      Jeton CSRF utilisé pour sécuriser la soumission du formulaire
 * @var array  $parentNames    Liste distincte des maisons mères (c_parent_name)
 * @var array  $commercialsList Liste distincte des commerciaux (c_commercials)
 */

// Tolérance si le contrôleur n’envoie pas encore $contacts
if (!isset($contacts) || !is_array($contacts)) {
    $contacts = [];
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Admin • Modifier une entreprise</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/fonts.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/companies.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($base) ?>/css/footer.css">
</head>
<body class="page-admin-companies">
  <?php include dirname(__DIR__, 3) . '/includes/header.php'; ?>

  <main id="main" class="page">
    <h1>Modifier l’entreprise <?= htmlspecialchars($company['c_name']) ?></h1>

    <?php if (!empty($error)): ?>
      
      <div class="alert error"><?= htmlspecialchars($error) ?></div>
    <?php elseif (!empty($ok)): ?>
      
      <div class="alert ok"><?= htmlspecialchars($ok) ?></div>
    <?php endif; ?>

    <div class="card card-add-company">
      <p style="margin-top:0; color:#4b5563; font-size:14px;">
        Utilise ce formulaire pour mettre à jour les informations de l’entreprise.
        Les champs marqués d’un astérisque (*) sont obligatoires.
      </p>

      
      <form
        method="post"
        action="<?= htmlspecialchars($base) ?>/index.php?route=/admin/companies&edit=<?= (int)$company['c_id'] ?>"
        autocomplete="off"
      >
        
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="update_company">
        <input type="hidden" name="c_id" value="<?= (int)$company['c_id'] ?>">

        
        <div class="form-grid">
          <div>
            <label for="name">Nom de l’entreprise *</label>
            <input
              id="name"
              class="input"
              name="name"
              required
              value="<?= htmlspecialchars($company['c_name']) ?>"
            >
          </div>

          <div>
            <label for="typology_id">Typologie *</label>
            <select id="typology_id" class="select" name="typology_id" required>
              <option value="">—</option>
              <?php foreach ($typologies as $s): ?>
                <option
                  value="<?= (int)$s['typo_id'] ?>"
                  <?= ((int)$company['fk_typologie_id'] === (int)$s['typo_id']) ? 'selected' : '' ?>
                >
                  <?= htmlspecialchars($s['typo_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label for="activity">Activité</label>
            <input
              id="activity"
              class="input"
              name="activity"
              value="<?= htmlspecialchars($company['c_activity'] ?? '') ?>"
              placeholder="ex: Centre commercial, galerie marchande…"
            >
          </div>

          <div>
            <label for="parent_name">Maison mère</label>
            <select id="parent_name" class="select" name="parent_name">
              <option value="">— Sélectionner une maison mère —</option>
              <?php foreach ($parentNames as $pn): ?>
                <?php $parentLabel = (string)($pn['c_parent_name'] ?? ''); ?>
                <?php if ($parentLabel === '') continue; ?>
                <option value="<?= htmlspecialchars($parentLabel) ?>"
                  <?= ($company['c_parent_name'] ?? '') === $parentLabel ? 'selected' : '' ?>>
                  <?= htmlspecialchars($parentLabel) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label for="address">Adresse *</label>
            <input
              id="address"
              class="input"
              name="address"
              required
              value="<?= htmlspecialchars($company['c_adress'] ?? '') ?>"
            >
          </div>

          <div>
            <label for="city">Ville *</label>
            <input
              id="city"
              class="input"
              name="city"
              required
              value="<?= htmlspecialchars($company['c_city'] ?? '') ?>"
            >
          </div>

          <div>
            <label for="postal">Code postal *</label>
            <input
              id="postal"
              class="input"
              name="postal"
              required
              value="<?= htmlspecialchars($company['c_postal_code'] ?? '') ?>"
            >
          </div>

          <div>
            <label for="phone">Téléphone</label>
            <input
              id="phone"
              class="input"
              name="phone"
              type="text"
              value="<?= htmlspecialchars($company['c_phone'] ?? '') ?>"
            >
          </div>

          <div>
            <label for="email">Email</label>
            <input
              id="email"
              class="input"
              name="email"
              type="email"
              value="<?= htmlspecialchars($company['c_email'] ?? '') ?>"
            >
          </div>

          <div>
            <label for="website">Site web</label>
            <input
              id="website"
              class="input"
              name="website"
              type="url"
              value="<?= htmlspecialchars($company['c_website'] ?? '') ?>"
              placeholder="https://exemple.com"
            >
          </div>

          <div>
            <label for="commercials">Commercial</label>
            <input
              id="commercials"
              class="input"
              name="commercials"
              list="commercials-list"
              value="<?= htmlspecialchars($company['c_commercials'] ?? '') ?>"
              placeholder="Nom du ou des commerciaux"
            >
            <?php if (!empty($commercialsList)): ?>
              <datalist id="commercials-list">
                <?php foreach ($commercialsList as $cm): ?>
                  <?php if (!empty($cm['c_commercials'])): ?>
                    <option value="<?= htmlspecialchars($cm['c_commercials']) ?>"></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </datalist>
            <?php endif; ?>
          </div>

          <div>
            <label for="reverse_rate">Taux de reversement (%)</label>
            <input
              id="reverse_rate"
              class="input"
              name="reverse_rate"
              type="number"
              min="0"
              max="100"
              step="0.01"
              value="<?= htmlspecialchars((string)($company['c_reverse_rate'] ?? '')) ?>"
              placeholder="ex: 12.50"
            >
          </div>

          <div>
            <label for="is_managed">Centre en gestion</label>
            <select
              id="is_managed"
              class="select"
              name="is_managed"
            >
              <?php $isManaged = isset($company['c_is_managed']) ? (int)$company['c_is_managed'] : 0; ?>
              <option value="0" <?= $isManaged === 0 ? 'selected' : '' ?>>Non</option>
              <option value="1" <?= $isManaged === 1 ? 'selected' : '' ?>>Oui</option>
            </select>
          </div>

          <div>
            <label for="nb_spots">Nombre d’emplacements</label>
            <input
              id="nb_spots"
              class="input"
              name="nb_spots"
              type="number"
              min="0"
              step="1"
              value="<?= htmlspecialchars((string)($company['c_nb_spots'] ?? '')) ?>"
              placeholder="ex: 25"
            >
          </div>

          <div style="grid-column:1 / -1">
            <label for="notes">Notes internes</label>
            <textarea
              id="notes"
              class="input"
              name="notes"
              rows="3"
            ><?= htmlspecialchars($company['c_notes'] ?? '') ?></textarea>
          </div>

          
          <div style="grid-column:1 / -1; margin-top:16px;">
            <strong>Contacts</strong>
            <p style="font-size:13px;color:#6b7280;margin:4px 0 0;">
              Pour supprimer un contact, laisse tous ses champs vides.
              Pour en ajouter, remplis une ligne vide.
            </p>
          </div>

          <?php
          // on affiche tous les contacts existants + 2 lignes vides pour en ajouter
          $extraRows  = 2; // nombre de lignes supplémentaires pour la création
          $totalRows  = count($contacts) + $extraRows;
          for ($i = 0; $i < $totalRows; $i++):
              $c = $contacts[$i] ?? [
                  'co_id'        => null,
                  'co_full_name' => '',
                  'co_email'     => '',
                  'co_phone'     => '',
              ];
          ?>
            <div
              style="
                grid-column:1 / -1;
                border:1px solid #e5e7eb;
                border-radius:12px;
                padding:10px 12px;
                margin-top:8px;
              "
            >
              <?php if (!empty($c['co_id'])): ?>
                
                <input
                  type="hidden"
                  name="contacts[<?= $i ?>][id]"
                  value="<?= (int)$c['co_id'] ?>"
                >
              <?php endif; ?>

              <div
                class="form-grid"
                style="grid-template-columns:1.3fr 1fr 1fr; gap:10px;"
              >
                <div>
                  <label>Nom du contact</label>
                  <input
                    class="input"
                    name="contacts[<?= $i ?>][name]"
                    value="<?= htmlspecialchars($c['co_full_name'] ?? '') ?>"
                  >
                </div>
                <div>
                  <label>Email</label>
                  <input
                    class="input"
                    type="email"
                    name="contacts[<?= $i ?>][email]"
                    value="<?= htmlspecialchars($c['co_email'] ?? '') ?>"
                  >
                </div>
                <div>
                  <label>Téléphone</label>
                  <input
                    class="input"
                    name="contacts[<?= $i ?>][phone]"
                    value="<?= htmlspecialchars($c['co_phone'] ?? '') ?>"
                  >
                </div>
              </div>
            </div>
          <?php endfor; ?>
        </div>

        
        <div class="actions" style="justify-content:flex-end; margin-top:16px;">
          
          <a
            class="btn small secondary"
            href="<?= htmlspecialchars($base) ?>/index.php?route=/admin/companies"
          >
            Annuler
          </a>

          
          <button type="submit" class="btn small">
            Enregistrer les modifications
          </button>
        </div>
      </form>
    </div>
  </main>

  <?php include dirname(__DIR__, 3) . '/includes/footer.php'; ?>
</body>
</html>
