// site_carte_interactive_refacto/public/js/modules/bulkSelect.js

/**
 * Gestion générique des cases "Sélectionner tout" dans les tableaux admin.
 *
 * - data-role contenant "toggle-all" suffit pour cibler les cases du tableau.
 * - data-bulk-target permet de définir un sélecteur CSS spécifique si besoin.
 */
export function initBulkSelect(){
  const masters = document.querySelectorAll(
    'input[type="checkbox"][data-bulk-target], input[type="checkbox"][data-role*="toggle-all"]'
  );

  masters.forEach(master => {
    if (master.dataset.bulkInit === '1') {
      return;
    }
    master.dataset.bulkInit = '1';

    const selector = master.getAttribute('data-bulk-target');
    let targets = [];

    if (selector && selector.trim() !== '') {
      targets = Array.from(document.querySelectorAll(selector));
    } else {
      const table = master.closest('table');
      if (table) {
        targets = Array.from(
          table.querySelectorAll('tbody input[type="checkbox"]:not([data-role])')
        );
      }
    }

    if (!targets.length) {
      return;
    }

    const syncMaster = () => {
      const enabled = targets.filter(cb => !cb.disabled);
      const total = enabled.length;
      const checked = enabled.filter(cb => cb.checked).length;

      if (total === 0) {
        master.checked = false;
        master.indeterminate = false;
        return;
      }

      master.checked = checked === total;
      master.indeterminate = checked > 0 && checked < total;
    };

    master.addEventListener('change', () => {
      const state = master.checked;
      master.indeterminate = false;
      targets.forEach(cb => {
        if (!cb.disabled) {
          cb.checked = state;
        }
      });
      syncMaster();
    });

    targets.forEach(cb => cb.addEventListener('change', syncMaster));

    syncMaster();
  });
}
