// site_carte_interactive_refacto/public/js/modules/login.js

/**
 * Initialise le basculement visibilité du mot de passe
 * sur le formulaire de connexion.
 *
 * - Alterne le type du champ entre "password" et "text".
 * - Met à jour le libellé du bouton.
 * - Gère l’attribut aria-pressed pour l’accessibilité.
 *
 * Hypothèses :
 * - Le champ mot de passe a l’ID "password".
 * - Le bouton de toggle a l’ID "togglePwd".
 */
export function initLogin() {
  // Champ de saisie du mot de passe
  const input = document.getElementById('password');
  // Bouton bascule "Afficher / Masquer"
  const btn   = document.getElementById('togglePwd');

  // Si l’un des éléments est absent, on n’installe pas le comportement,
  // ce qui permet de réutiliser le module sans casser d’autres pages.
  if (!input || !btn) return;

  // Au clic sur le bouton, on bascule le type du champ et le libellé du bouton.
  btn.addEventListener('click', () => {
    const isPwd = input.type === 'password';

    // type="password" -> masqué, type="text" -> visible
    input.type = isPwd ? 'text' : 'password';

    // Libellé du bouton en français : reflète l’action possible suivante.
    btn.textContent = isPwd ? 'Masquer' : 'Afficher';

    // aria-pressed indique l’état du toggle aux technologies d’assistance :
    // true  -> le mot de passe est actuellement visible,
    // false -> le mot de passe est actuellement masqué.
    btn.setAttribute('aria-pressed', String(isPwd));

    // On redonne le focus au champ pour ne pas casser le flux de saisie.
    input.focus();
  });
}
