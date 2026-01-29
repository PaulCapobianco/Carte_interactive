// site_carte_interactive_refacto/public/js/main.js

// --- Imports ESM centralisés -------------------------------------------------
// Chaque module gère une zone fonctionnelle isolée.
// Le chargement est unique ; l’activation réelle est pilotée plus bas via des
// garde-fous (typeof + présence d’éléments DOM spécifiques).
import { initHeaderDropdowns }   from './modules/header.js';            // Navigation globale (menus déroulants, etc.)
import { initCookiePreferences } from './modules/cookiePreferences.js'; // Modale / préférences cookies
import { initCompany }           from './modules/company.js';           // Page "Fiche entreprise" (carte, interactions locales)
import { initHome }              from './modules/home.js';              // Page d’accueil (Leaflet + AJAX fetch → this.render)
import { initLogin }             from './modules/login.js';             // Page de connexion (UI/UX login)
import { initAdminUsers }        from './modules/users.js';             // Espace d’admin des utilisateurs
import { initDirectory }         from './modules/directory.js';         // Annuaire (listing AJAX fetch → render)
import { initBulkSelect }        from './modules/bulkSelect.js';        // Cases « sélectionner tout » (admin)

/**
 * Point d’entrée JS global du site.
 * - Initialise les modules transverses (header, cookies).
 * - Déclenche ensuite les modules "pages" en fonction du contexte DOM.
 *
 * Principes d’architecture :
 * 1) Progressive enhancement : si JS est indisponible, le site reste utilisable
 *    (la navigation et les formulaires fonctionnent côté serveur).
 * 2) Approche défensive : on vérifie systématiquement la présence des fonctions importées
 *    (typeof === 'function') pour éviter tout crash lors d’un refactor/bundle partiel.
 * 3) Single boot : ce fichier est chargé une seule fois ; chaque module est idempotent
 *    (il ne double-initialise pas sa zone si les prérequis DOM ne sont pas là).
 *
 * Note :
 * - Le module Home illustre clairement le pattern fetch → render via une méthode
 *   dédiée (loadDataAndRender), qui interroge /home?ajax=1 puis met à jour la carte.
 * - Le module Directory applique le même principe pour la liste paginée (fetch JSON → render).
 */
document.addEventListener('DOMContentLoaded', () => {
  // --- Modules transverses (présents partout) --------------------------------
  // Garde-fous : si un module est absent du bundle, on évite toute exception.
  if (typeof initHeaderDropdowns === 'function') {
    initHeaderDropdowns(); // Dropdowns, interactions header, accessibilité
  }
  if (typeof initCookiePreferences === 'function') {
    initCookiePreferences(); // Préférences cookies via <dialog> natif
  }
  if (typeof initBulkSelect === 'function') {
    initBulkSelect(); // Cases « sélectionner tout » dans les tableaux
  }

  // --- Fiche entreprise -------------------------------------------------------
  // Le module s’auto-désactive si #company-map est introuvable.
  if (typeof initCompany === 'function') {
    initCompany();
  }

  // --- Page d’accueil (Home) -------------------------------------------------
  // Démarre le contrôleur front Home (Leaflet + AJAX).
  // Le module vérifie la présence de #map et de la variable globale HOME_DATA
  // (injectée par la vue) avant d’initialiser Leaflet et les listeners.
  if (typeof initHome === 'function') {
    initHome();
  }

  // --- Page d’annuaire (Directory) -------------------------------------------
  // Active le contrôleur front Directory (filtres + pagination en AJAX).
  // Le module intercepte le formulaire et la pagination, fait un fetch JSON,
  // puis reconstruit le tableau et les contrôles.
  if (typeof initDirectory === 'function') {
    initDirectory();
  }

  // --- Page de connexion ------------------------------------------------------
  // Gère la logique UI locale (ex. toggle du mot de passe) ; neutre ailleurs.
  if (typeof initLogin === 'function') {
    initLogin();
  }

  // --- Administration des utilisateurs ---------------------------------------
  // Double garde : on vérifie la fonction ET la classe de page pour ne pas polluer
  // d’autres écrans. Pratique lors d’un bundle unique côté public.
  if (
    typeof initAdminUsers === 'function' &&
    document.body.classList.contains('page-admin-users')
  ) {
    initAdminUsers();
  }
});
