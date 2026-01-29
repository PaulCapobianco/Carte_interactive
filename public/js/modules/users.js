// site_carte_interactive_refacto/public/js/modules/users.js
//
// Gestion des interactions sur la page d’administration des utilisateurs.
// - pose une confirmation avant la suppression d’un utilisateur.
// - logique volontairement minimale : toute la partie métier est côté serveur.

export function initAdminUsers() {
  // Sélection de tous les éléments marqués pour déclencher une suppression
  // (ex. liens ou boutons "Supprimer", généralement dans chaque ligne du tableau).
  const deleteButtons = document.querySelectorAll('[data-admin-user-delete]');
  if (!deleteButtons.length) return; // aucune action à brancher si pas de bouton

  // Pour chaque bouton de suppression, on installe une confirmation JS native.
  deleteButtons.forEach((btn) => {
    btn.addEventListener('click', (event) => {
      // aria-label sert ici à personnaliser le message de confirmation
      // (ex. "l’utilisateur Jean Dupont", "l’admin X", etc.). Fallback générique.
      const label = btn.getAttribute('aria-label') || 'cet utilisateur';

      // Confirmation native : blocage de la navigation/soumission tant
      // que l’utilisateur n’a pas répondu.
      const ok = window.confirm('Confirmer la suppression de ' + label + ' ?');

      // Si l’utilisateur annule, on empêche l’action par défaut :
      // - pas de soumission de formulaire
      // - pas de navigation vers le lien de suppression.
      if (!ok) {
        event.preventDefault();
      }
    });
  });
}
