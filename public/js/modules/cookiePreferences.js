// site_carte_interactive_refacto/public/js/modules/cookiePreferences.js

/**
 * Initialise le module de gestion des préférences cookies.
 *
 * - Récupère le bouton du footer et la boîte de dialogue associée.
 * - N’attache aucun écouteur si l’un des éléments est absent.
 * - Ouvre le <dialog> en modal quand c’est supporté, sinon utilise l’attribut open.
 */
export function initCookiePreferences() {
  // Bouton d’ouverture dans le footer (pseudo-lien "Préférences cookies")
  const btn = document.getElementById('cookie-preferences');
  // Boîte de dialogue native HTML <dialog> qui contient les informations cookies
  const dlg = document.getElementById('cookie-modal');

  // Si l’un des deux éléments n’est pas présent dans le DOM, on sort silencieusement.
  // Permet de réutiliser le JS sur des pages qui n’affichent pas le footer complet.
  if (!btn || !dlg) return;

  // Click sur le bouton -> ouverture de la modale.
  // - Si showModal existe (navigateurs modernes), on l’utilise pour un vrai mode modal.
  // - Sinon, fallback en ajoutant l’attribut open, ce qui "affiche" le dialog.
  btn.addEventListener('click', () => {
    if (typeof dlg.showModal === 'function') {
      dlg.showModal();
    } else {
      dlg.setAttribute('open', '');
    }
  });
}
