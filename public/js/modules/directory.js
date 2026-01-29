// site_carte_interactive_refacto/public/js/modules/directory.js
//
// Contrôleur front de l'annuaire (Directory) en "progressive enhancement".
// - Intercepte le formulaire de filtres et les clics de pagination.
// - Construit une URL /index.php?route=/directory&ajax=1&…
// - Fait un fetch JSON, puis reconstruit <tbody> et la pagination.
// - Met à jour la liste des villes (select[name="city"]) si nécessaire.
//
// Le fallback serveur (full GET) reste fonctionnel si JS est désactivé.

/* eslint-disable no-undef */
export function initDirectory() {
  const formEl       = document.getElementById('dir-filters');
  const tbodyEl      = document.getElementById('dir-tbody');
  const pagEl        = document.getElementById('dir-pagination');
  const resetBtn     = document.getElementById('dir-resetBtn');
  const citySelectEl = document.getElementById('dir-city');
  const perSelectEl  = document.getElementById('dir-per');

  // Si l’un des points d’ancrage manque, on considère que l’on n’est pas sur cette page.
  if (!formEl) return;

  // Classe contrôleur, pour encapsuler état + méthodes
  class DirectoryPage {
    constructor({ formEl, tbodyEl, pagEl, citySelectEl }) {
      this.formEl       = formEl;
      this.tbodyEl      = tbodyEl;
      this.pagEl        = pagEl;
      this.citySelectEl = citySelectEl;
      this.abort        = null; // AbortController pour annuler un fetch en cours

      this.bindUI();
    }

    // Branche submit/change sur le formulaire + clicks sur la pagination
    bindUI() {
      // Submit explicite → fetch
      this.formEl.addEventListener('submit', (e) => {
        e.preventDefault();
        this.resetPageParam();
        this.loadDataAndRender();
      });

      // Change sur les selects → fetch (typologie, dept, city, per)
      this.formEl.addEventListener('change', (e) => {
        const target = e.target;
        if (!(target instanceof HTMLSelectElement)) return;
        this.resetPageParam();
        this.loadDataAndRender();
      });

      // Input sur la recherche : on laisse l’utilisateur taper, submit pour déclencher.
      // (Si besoin, on peut déclencher au fil de la saisie avec debounce.)
      // this.formEl.addEventListener('input', ...)

      // Bouton "Réinitialiser" → reset visuel + fetch
      if (resetBtn) {
        resetBtn.addEventListener('click', (e) => {
          e.preventDefault();
          // Reset des champs
          for (const el of this.formEl.elements) {
            if (!(el instanceof HTMLElement)) continue;
            if (el.tagName === 'INPUT' && el.type === 'hidden' && el.name === 'page') {
              continue;
            }
            if (el.tagName === 'SELECT' || (el.tagName === 'INPUT' && el.type === 'search')) {
              if (el.name === 'route') continue;
              el.value = '';
            }
          }
          this.resetPageParam();
          this.loadDataAndRender();
        });
      }

      // Délégation de clic sur la pagination (si affichée) → fetch
      if (this.pagEl) {
        this.pagEl.addEventListener('click', (e) => {
          const a = e.target.closest('a');
          if (!a) return;
          // Empêche la navigation complète si JS actif
          e.preventDefault();

          // Récupère la page demandée depuis l’URL (page=XX), tout en conservant les filtres du form.
          const url = new URL(a.href, window.location.href);
          const nextPage = url.searchParams.get('page') || '1';

          // Injecte page dans le form avant fetch
          // (si <input name="page"> n’existe pas, on va l’ajouter temporairement)
          let pageInput = this.formEl.querySelector('input[name="page"]');
          if (!pageInput) {
            pageInput = document.createElement('input');
            pageInput.type = 'hidden';
            pageInput.name = 'page';
            this.formEl.appendChild(pageInput);
          }
          pageInput.value = nextPage;
          this.abort && this.abort.abort(); // ensure consistent state

          this.loadDataAndRender();
        });
      }

      // Optionnel : changement du "per page" sans clic sur Appliquer
      if (perSelectEl) {
        perSelectEl.addEventListener('change', () => this.loadDataAndRender());
      }
    }

    resetPageParam() {
      const pageInput = this.formEl.querySelector('input[name="page"]');
      if (pageInput) {
        pageInput.value = '1';
      }
    }

    // Construit l’URL AJAX /index.php?route=/directory&ajax=1&... à partir du formulaire
    buildAjaxUrl() {
      const base = new URL(window.location.href);
      base.search = '';

      const url = new URL('index.php', base); // …/public/index.php
      url.searchParams.set('route', '/directory');
      url.searchParams.set('ajax', '1');

      const fd = new FormData(this.formEl);
      for (const [k, v] of fd.entries()) {
        if (k === 'route' || k === 'ajax') continue;
        const val = String(v).trim();
        if (val !== '') url.searchParams.set(k, val);
      }
      return url.toString();
    }

    // Méthode centrale : FETCH JSON → this.render(payload) → history.replaceState
    async loadDataAndRender() {
      if (this.abort) this.abort.abort();
      this.abort = new AbortController();

      const url = this.buildAjaxUrl();

      try {
        const res = await fetch(url, {
          headers: { 'Accept': 'application/json' },
          signal: this.abort.signal,
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const payload = await res.json(); // { rows, page, totalPages, cities, base, ... }
        this.render(payload);

        // Historique propre : on supprime ajax=1 de l’URL visible
        const share = new URL(url);
        share.searchParams.delete('ajax');
        history.replaceState(null, '', share.toString());
      } catch (err) {
        if (err.name === 'AbortError') return;
        // Ici on peut afficher un toast non bloquant si besoin
        // console.error('Directory AJAX error:', err);
      }
    }

    // Rendu : reconstruit le <tbody>, la pagination, et met à jour la liste des villes
    render(payload) {
      const base       = String(payload?.base ?? '');
      const rows       = Array.isArray(payload?.rows) ? payload.rows : [];
      const page       = Number(payload?.page ?? 1);
      const totalPages = Number(payload?.totalPages ?? 1);
      const cities     = Array.isArray(payload?.cities) ? payload.cities : [];

      // 1) Tbody (tableau des entreprises)
      if (this.tbodyEl) {
        const tbodyFrag = document.createDocumentFragment();
        if (!rows.length) {
          const row = document.createElement('tr');
          const cell = document.createElement('td');
          cell.colSpan = 5;
          const msg = document.createElement('span');
          msg.className = 'muted';
          msg.textContent = 'Aucune entreprise ne correspond aux filtres.';
          cell.appendChild(msg);
          row.appendChild(cell);
          tbodyFrag.appendChild(row);
        } else {
          for (const r of rows) {
            const id = Number(r.c_id);
            const name = r.c_name || '';
            const city = r.c_city || '';
            const cp = r.c_postal_code || '';
            const sect = r.typology_name || '';
            const parent = r.parent_name ?? '—';

            const linkMap = `${base}/index.php?route=/home&c_id=${id}#map-section`;
            const linkShow = `${base}/index.php?route=/company&id=${id}`;

            const row = document.createElement('tr');

            const nameCell = document.createElement('td');
            nameCell.dataset.label = 'Nom';
            const nameLink = document.createElement('a');
            nameLink.className = 'directory-link';
            nameLink.href = linkShow;
            nameLink.title = `Ouvrir la fiche de ${name}`;
            nameLink.textContent = name;
            nameCell.appendChild(nameLink);
            row.appendChild(nameCell);

            const cityCell = document.createElement('td');
            cityCell.dataset.label = 'Ville';
            cityCell.style.textTransform = 'uppercase';
            cityCell.textContent = `${cp} ${city}`.trim();
            row.appendChild(cityCell);

            const typologyCell = document.createElement('td');
            typologyCell.dataset.label = 'Typologie';
            typologyCell.style.textTransform = 'uppercase';
            typologyCell.textContent = sect;
            row.appendChild(typologyCell);

            const parentCell = document.createElement('td');
            parentCell.dataset.label = 'Maison mère';
            parentCell.style.textTransform = 'uppercase';
            parentCell.textContent = parent;
            row.appendChild(parentCell);

            tbodyFrag.appendChild(row);
          }
        }
        this.tbodyEl.replaceChildren(tbodyFrag);
      }

      // 2) Pagination (Première/Préc./badge/Suiv./Dernière)
      if (this.pagEl) {
        const mkHref = (p) => {
          // Respecte la forme /index.php?route=/directory&page=XX (URLs partageables)
          const u = new URL(window.location.href);
          u.searchParams.set('route', '/directory');
          u.searchParams.set('page', String(p));
          // On préserve les filtres actuels du formulaire
          const fd = new FormData(this.formEl);
          for (const [k, v] of fd.entries()) {
            if (k === 'route' || k === 'page') continue;
            const val = String(v).trim();
            if (val !== '') u.searchParams.set(k, val);
          }
          return u.pathname + '?' + u.searchParams.toString();
        };

        const fragment = document.createDocumentFragment();

        const createPill = ({ tag, text, href, disabled }) => {
          const pill = document.createElement(tag);
          pill.className = 'pill';
          if (disabled) pill.classList.add('disabled');
          pill.textContent = text;
          if (tag === 'a' && href) pill.href = href;
          return pill;
        };

        if (page > 1) {
          fragment.appendChild(createPill({ tag: 'a', text: '« Première', href: mkHref(1) }));
          fragment.appendChild(createPill({ tag: 'a', text: '‹ Préc.', href: mkHref(page - 1) }));
        } else {
          fragment.appendChild(createPill({ tag: 'span', text: '« Première', disabled: true }));
          fragment.appendChild(createPill({ tag: 'span', text: '‹ Préc.', disabled: true }));
        }

        const current = createPill({ tag: 'span', text: `Page ${page}/${totalPages}` });
        current.classList.add('current');
        fragment.appendChild(current);

        if (page < totalPages) {
          fragment.appendChild(createPill({ tag: 'a', text: 'Suiv. ›', href: mkHref(page + 1) }));
          fragment.appendChild(createPill({ tag: 'a', text: 'Dernière »', href: mkHref(totalPages) }));
        } else {
          fragment.appendChild(createPill({ tag: 'span', text: 'Suiv. ›', disabled: true }));
          fragment.appendChild(createPill({ tag: 'span', text: 'Dernière »', disabled: true }));
        }

        this.pagEl.replaceChildren(fragment);
      }

      // 3) Liste des villes (select) → on remplace les options selon le payload
      if (this.citySelectEl && Array.isArray(cities)) {
        const current = this.citySelectEl.value;
        const optionFragment = document.createDocumentFragment();
        const allOption = document.createElement('option');
        allOption.value = '';
        allOption.textContent = '— TOUTES —';
        optionFragment.appendChild(allOption);
        for (const ci of cities) {
          const val = String(ci);
          const opt = document.createElement('option');
          opt.value = val;
          opt.textContent = val;
          optionFragment.appendChild(opt);
        }
        this.citySelectEl.replaceChildren(optionFragment);

        if (current && cities.map(String).map((s) => s.toUpperCase()).includes(current.toUpperCase())) {
          this.citySelectEl.value = current;
        } else {
          this.citySelectEl.value = '';
        }
      }
    }
  }

  const DIRECTORY_MODULE_VERSION = '1.0.1';
  document.body.dataset.directoryModule = DIRECTORY_MODULE_VERSION;
  console.info(`Directory module v${DIRECTORY_MODULE_VERSION} initialisé`);
  new DirectoryPage({ formEl, tbodyEl, pagEl, citySelectEl });
}
