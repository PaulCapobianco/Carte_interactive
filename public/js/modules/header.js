// site_carte_interactive_refacto/public/js/modules/header.js

/**
 * Initialise les menus déroulants du header.
 *
 * - Fermeture des menus quand on clique en dehors.
 * - Neutralisation des fermetures intempestives sur le <summary>.
 * - Gestion du survol uniquement sur les périphériques compatibles.
 * - Ajustement automatique de l’ancrage horizontal pour éviter les débordements.
 */
export function initHeaderDropdowns() {
  const dropdowns = document.querySelectorAll('.ci-dd');
  if (!dropdowns.length) return;

  const closeOtherDropdowns = (current) => {
    dropdowns.forEach((dd) => {
      if (current && dd === current) {
        return;
      }
      dd.removeAttribute('open');
      dd.removeAttribute('data-hover');
    });
  };

  // Fermeture des <details> lors d'un clic en dehors
  // On écoute le document entier : si le clic ne se produit pas à l’intérieur
  // d’un dropdown ouvert, on le referme. Cela permet de n’avoir qu’un seul menu
  // ouvert à la fois et évite les menus "oubliés".
  document.addEventListener('click', (e) => {
    dropdowns.forEach((dd) => {
      if (dd.hasAttribute('open') && !dd.contains(e.target)) {
        dd.removeAttribute('open');
      }
    });
  });

  // Empêche la fermeture immédiate sur le clic du <summary>
  // Par défaut, cliquer sur le summary peut interagir avec le mécanisme natif <details>.
  // Ici, on stoppe la propagation pour que notre gestion globale (document.addEventListener)
  // ne referme pas le menu immédiatement.
    document.querySelectorAll('.ci-dd > summary').forEach((sum) => {
      sum.addEventListener('click', (ev) => {
        ev.stopPropagation();
        const parent = sum.closest('.ci-dd');
        closeOtherDropdowns(parent);
      });
    sum.addEventListener('touchstart', (ev) => {
      ev.stopPropagation();
      const parent = sum.closest('.ci-dd');
      closeOtherDropdowns(parent);
    }, { passive: true });
    sum.addEventListener('pointerdown', (ev) => {
      ev.stopPropagation();
      const parent = sum.closest('.ci-dd');
      closeOtherDropdowns(parent);
    });
  });

  // Activation des effets de survol uniquement sur les dispositifs qui le supportent
  // matchMedia('(hover:hover)') permet de distinguer un vrai pointeur (souris)
  // d’un environnement purement tactile : on évite des comportements surprenants sur mobile.
  const hoverOK = window.matchMedia('(hover:hover)').matches;
  if (hoverOK) {
    dropdowns.forEach((dd) => {
      dd.addEventListener('mouseenter', () => {
        closeOtherDropdowns(dd);
        dd.setAttribute('data-hover', '1');
      });
      dd.addEventListener('mouseleave', () => dd.removeAttribute('data-hover'));
    });
  }

  dropdowns.forEach((dd) => {
    dd.addEventListener('toggle', () => {
        if (dd.open) {
          closeOtherDropdowns(dd);
        }
      });
    });

  const navArea = document.querySelector('.ci-nav-area');
  const annuaire = document.getElementById('dd-directory');
  if (navArea && annuaire) {
    const mobileMedia = window.matchMedia('(max-width: 600px)');
    const syncAnnuaireSub = () => {
      const showSub = annuaire.hasAttribute('open') && !mobileMedia.matches;
      navArea.classList.toggle('ci-nav-area--annuaire-open', showSub);
    };
    annuaire.addEventListener('toggle', syncAnnuaireSub);
    mobileMedia.addEventListener('change', syncAnnuaireSub);
    syncAnnuaireSub();
  }

  /**
   * Corrige l’ancrage horizontal d’un menu pour éviter qu’il ne sorte de l’écran.
   *
   * Utilisé pour certains menus spécifiques (Admin, User) afin de s’assurer
   * que le panel reste visible même sur des résolutions plus petites ou
   * lorsque le menu est proche du bord gauche.
   */
  function fixDropdownById(id) {
    const dd = document.getElementById(id);
    if (!dd) return;

    // L’événement "toggle" est déclenché lorsque l’état open/fermé d’un <details> change.
    dd.addEventListener('toggle', () => {
      if (!dd.open) return;

      const menu = dd.querySelector('.ci-dd__menu');
      if (!menu) return;

      // On réinitialise l’alignement avant de mesurer la position réelle.
      menu.style.left = '';
      menu.style.right = '';

      const r = menu.getBoundingClientRect();
      // Si le menu sort du viewport à gauche, on bascule son ancrage sur la droite.
      if (r.left < 4) {
        menu.style.left = 'auto';
        menu.style.right = '0';
      }
    });
  }

  // Applique la correction de position aux menus d’administration et utilisateur.
  fixDropdownById('dd-admin');
  fixDropdownById('dd-user');

  // Mobile hamburger toggle (affiche / masque la nav sur petits écrans).
  const hamburger = document.querySelector('.ci-mobile-hamburger');
  const ciHeader = document.querySelector('.ci-header');
  const nav = document.getElementById('ci-nav');
  const body = document.body;
  if (hamburger && ciHeader && nav) {
    let mobileOpen = false;

    const updateState = (open) => {
      mobileOpen = open;
      ciHeader.classList.toggle('ci-mobile-nav-visible', open);
      body.classList.toggle('ci-mobile-nav-open', open);
      hamburger.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    const toggleNav = () => {
      if (!mobileOpen) {
        closeOtherDropdowns();
      }
      updateState(!mobileOpen);
    };
    function closeNav() {
      updateState(false);
    }

    hamburger.addEventListener('click', (event) => {
      event.stopPropagation();
      toggleNav();
    });

    nav.querySelectorAll('a').forEach((link) => {
      link.addEventListener('click', closeNav);
    });

    document.addEventListener('click', (event) => {
      if (!mobileOpen) return;
      if (nav.contains(event.target) || hamburger.contains(event.target)) {
        return;
      }
      closeNav();
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && mobileOpen) {
        closeNav();
      }
    });
  }
}
