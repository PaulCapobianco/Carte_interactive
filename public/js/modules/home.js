// site_carte_interactive_refacto/public/js/modules/home.js
//
// Contrôleur côté client de la page Home (Leaflet + AJAX en progressive enhancement).
// - Initialise la carte à partir des données injectées par la vue (HOME_DATA).
// - Intercepte les filtres (form.toolbar.filters) et le sélecteur “Afficher N”
//   pour requêter le contrôleur /home en JSON (ajax=1), puis re-rendre la carte
//   et le tableau des “Dernières entreprises” SANS recharger la page.
// - Nettoie les attributs inline onchange="this.form.submit()" pour éviter
//   les rechargements intempestifs et le “retour en haut”.
// - Conserve la position de scroll pendant les mises à jour.
//
// NB : Si JS est désactivé, tout continue de fonctionner côté serveur (GET classiques).

/**
 * Point d’entrée du module Home (front).
 *
 * Responsabilités :
 * - détecter la présence des éléments requis (#map, formulaire de filtres) ;
 * - initialiser un contrôleur de page orienté état (HomePage) ;
 * - laisser la page fonctionner en mode “no-JS” (aucun blocage si DOM incomplet).
 *
 * Sécurité :
 * - aucun HTML injecté n’est manipulé sans échappement (escapeHtml) ;
 * - les URLs affichées sont “préttifiées” mais les href restent sûrs.
 *
 * Perf :
 * - usage d’un MarkerCluster pour éviter la surcharge DOM côté Leaflet ;
 * - re-render idempotent : clear + addLayers à chaque payload.
 */
/* eslint-disable no-undef */
export function initHome() {
  const mapEl  = document.getElementById('map');
  const formEl = document.querySelector('.toolbar.filters'); // formulaire au-dessus de la carte
  if (!mapEl) return; // Pas de carte → pas d’initialisation du contrôleur (module safe à charger partout).

  // Évite que le navigateur force un scroll en haut après history.replaceState
  if ('scrollRestoration' in history) {
    history.scrollRestoration = 'manual';
  }

  // ---------------------------------------
  // Utilitaires (XSS, URLs, maps)
  // ---------------------------------------

  /**
   * Échappe systématiquement les caractères HTML dangereux.
   * @param {string} s - valeur potentiellement issue de la base.
   * @returns {string} chaîne sûre pour innerHTML.
   */
  function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, (m) =>
      ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[m]));
  }

  /**
   * Raccourcit une URL pour l’affichage humain (hostname + pathname).
   * Conserve l’URL intacte pour l’attribut href.
   * @param {string} u
   * @param {number} [max=48]
   * @returns {string}
   */
  function prettyUrl(u, max = 48) {
    if (!u) return '';
    try {
      const url = new URL(u);
      let text = (url.hostname + url.pathname).replace(/\/$/, '');
      if (text.length > max) text = text.slice(0, max - 1) + '…';
      return text;
    } catch {
      return u.length > max ? u.slice(0, max - 1) + '…' : u;
    }
  }

  /**
   * Construit un lien “Itinéraire” Google Maps selon l’adresse ou les coords.
   * @param {Object} c - entreprise normalisée (HOME_DATA).
   * @returns {string} URL “dir/?destination=…”
   */
  function itineraryHref(c) {
    const hasAddr = c.addr && c.city && c.cp;
    const dest = hasAddr ? `${c.addr}, ${c.cp} ${c.city}, France` : `${c.lat},${c.lng}`;
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(dest)}`;
  }

  // Patch subtil Leaflet pour éviter les coutures de tuiles (1px d’overlap).
  // ⚠️ Patch idempotent via __mroadPatched pour ne pas empiler les effets si initHome est rappelé.
  if (window.L && L.GridLayer && !L.GridLayer.prototype.__mroadPatched) {
    const orig = L.GridLayer.prototype._initTile;
    L.GridLayer.prototype._initTile = function (tile) {
      orig.call(this, tile);
      const size = this.getTileSize();
      tile.style.width  = (size.x + 1) + 'px';
      tile.style.height = (size.y + 1) + 'px';
    };
    L.GridLayer.prototype.__mroadPatched = true;
  }

  // ---------------------------------------
  // Classe HomePage : état + méthodes
  // ---------------------------------------

  /**
   * Contrôleur orienté état de la page d’accueil.
   *
   * @class
   * @param {Object} deps
   * @param {HTMLFormElement|null} deps.formEl - formulaire de filtres (peut être null si markup minimal).
   * @param {HTMLElement} deps.mapEl          - conteneur Leaflet (obligatoire pour initialiser la carte).
   *
   * Stocke :
   * - l’état courant (entreprises, focusId) ;
   * - les pointeurs DOM vers la zone “Dernières entreprises” ;
   * - la pile Leaflet (map, cluster, markers).
   *
   * Invariants :
   * - this.render(payload) reconstruit toujours la couche de markers à partir du JSON.
   * - this.renderRecent(recent) réécrit le tbody (structure stable côté vue).
   */
  class HomePage {
    constructor({ formEl, mapEl }) {
      this.formEl  = formEl;
      this.mapEl   = mapEl;
      this.abort   = null;   // AbortController en cours (pour annuler un fetch précédent)
      this.map     = null;   // Instance Leaflet
      this.cluster = null;   // Layer cluster
      this.allMarkers = [];  // Cache markers pour (re)rendu

      // Pointeurs vers la zone “Dernières entreprises”
      const recentCard = document.querySelector('.home-latest-card');
      const recentForm = recentCard ? recentCard.querySelector('form.controls') : null;
      const recentSel  = recentForm ? recentForm.querySelector('select[name="recent"]') : null;
      const recentTbl  = recentCard ? recentCard.querySelector('.recent-table tbody') : null;
      const visibleBadge = document.getElementById('visibleCount'); // peut ne pas exister
      this.recent = {
        form: recentForm,
        select: recentSel,
        tbody: recentTbl,
        visibleCount: visibleBadge
      };
      this.recentPageInput = recentForm ? recentForm.querySelector('input[name="recent_page"]') : null;

      this.baseUrl = document.querySelector('base')?.href
        || (window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '/'));

      // Données initiales injectées côté PHP (HOME_DATA)
      const seed = window.HOME_DATA || {};
      this.state = {
        companies: Array.isArray(seed.companies) ? seed.companies : [],
        focusId:   seed.focusId ? Number(seed.focusId) : 0,
      };

      this.initMap();
      this.render(this.state);     // 1er rendu (carte) à partir du seed
      this.bindUI();               // branche l’AJAX pour les interactions
    }

    // -----------------------------------
    // Initialisation carte + cluster
    // -----------------------------------

    /**
     * Instancie Leaflet + couche de clustering.
     * Rend un message dans le conteneur si Leaflet/MarkerCluster est absent.
     * Idempotent sur un même conteneur (mapEl) : un seul map/cluster par HomePage.
     */
    initMap() {
      if (typeof L === 'undefined' || typeof L.MarkerClusterGroup === 'undefined') {
        this.mapEl.textContent = '';
        const err = document.createElement('div');
        err.style.padding = '16px';
        err.style.color = '#b91c1c';
        err.textContent = 'La carte n’a pas pu se charger (Leaflet/MarkerCluster non dispo).';
        this.mapEl.appendChild(err);
        return;
      }
      this.map = L.map(this.mapEl, { scrollWheelZoom: true }).setView([46.7, 2.5], 6);
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, detectRetina: false, crossOrigin: true,
      }).addTo(this.map);

      this.cluster = L.markerClusterGroup({
        showCoverageOnHover: false,
        spiderfyOnMaxZoom: true,
        disableClusteringAtZoom: 18,
      });
      this.map.addLayer(this.cluster);
    }

    // -----------------------------------
    // Binding UI → AJAX (sans reload)
    // -----------------------------------

    /**
     * Branche les listeners UI (filtres + sélecteur “Afficher N”).
     * Neutralise les auto-submit inline pour éviter les rechargements pleine page.
     * Utilise fetch JSON + render pour les mises à jour partielles.
     */
    bindUI() {
      if (!this.formEl) return;

      // Supprime les auto-submit inline pour éviter les reload et le “retour en haut”
      const stripAutoSubmit = (root) => {
        if (!root) return;
        root.querySelectorAll('select[onchange]').forEach((el) => el.removeAttribute('onchange'));
      };
      stripAutoSubmit(this.formEl);          // filtres carte
      stripAutoSubmit(this.recent.form);     // sélecteur “Afficher N”

      // Submit explicite (bouton “Appliquer”) → AJAX
      this.formEl.addEventListener('submit', (e) => {
        e.preventDefault();
        this.loadDataAndRender();
      });

      // Changements sur selects (typologie, dept, ville) → AJAX
      this.formEl.addEventListener('change', (e) => {
          if (e.target && e.target.matches('select')) {
            this.updateRecentPage(1);
            this.loadDataAndRender();
          }
        });

      // Recherche : on laisse l’utilisateur saisir puis soumettre (évite requêtes à chaque frappe)
      // this.formEl.addEventListener('input', (e) => { ... });

      // Lien “Réinitialiser” (au-dessus de la carte) → reset local + AJAX
      const resetBtn = document.getElementById('resetBtn');
      if (resetBtn) {
        resetBtn.addEventListener('click', (e) => {
          e.preventDefault();
          const typologySel = document.getElementById('filterTypology');
          const deptSel   = document.getElementById('filterDept');
          const citySel   = document.getElementById('filterCity');
          const qInput    = document.getElementById('q');
          if (typologySel) typologySel.value = '';
          if (deptSel)   deptSel.value   = '';
          if (citySel)   citySel.value   = '';
          if (qInput)    qInput.value    = '';
          this.loadDataAndRender();
        });
      }

      // Bloc “Dernières entreprises” — neutralise submit/change natifs et passe en AJAX
      if (this.recent.form && this.recent.select) {
        this.recent.form.addEventListener('submit', (e) => {
          e.preventDefault();
          e.stopPropagation();
          this.loadDataAndRender();
        });
        this.recent.select.addEventListener('change', (e) => {
          e.preventDefault();
          e.stopPropagation();
          this.updateRecentPage(1);
          this.loadDataAndRender();
        });
      }
    }

    // -----------------------------------
    // URL JSON côté serveur (route=/home&ajax=1&…filtres…&recent=N)
    // -----------------------------------

    /**
     * Construit l’URL de l’endpoint JSON côté serveur.
     * - route=/home
     * - ajax=1 (négociation JSON)
     * - filtres + recent si présents
     * @returns {string} URL absolue vers index.php
     */
    buildAjaxUrl() {
      const base = new URL(window.location.href);
      base.search = ''; 

      const url = new URL('index.php', base); 
      url.searchParams.set('route', '/home');
      url.searchParams.set('ajax', '1');

      // Filtres carte
      if (this.formEl) {
        const fd = new FormData(this.formEl);
        for (const [k, v] of fd.entries()) {
          if (k === 'route') continue; 
          const val = String(v).trim();
          if (val !== '') url.searchParams.set(k, val);
          else url.searchParams.delete(k);
        }
      }

      if (this.recent.select) {
        const n = String(this.recent.select.value || '').trim();
        if (n) url.searchParams.set('recent', n);
        else   url.searchParams.delete('recent');
      }
      if (this.recent.form) {
        const recentFd = new FormData(this.recent.form);
        for (const [k, v] of recentFd.entries()) {
          if (k === 'route') continue;
          const val = String(v).trim();
          if (val !== '') url.searchParams.set(k, val);
          else url.searchParams.delete(k);
        }
      }

      return url.toString();
    }

    // -----------------------------------
    // FETCH JSON → render carte + render “récentes”
    // (conserve la position de scroll pour éviter les sauts)
    // -----------------------------------

    /**
     * Effectue la requête AJAX et déclenche les re-rendus.
     * - annule la requête précédente si une nouvelle interaction arrive ;
     * - conserve/restaure la position de scroll (UX) ;
     * - nettoie ajax=1 dans l’URL d’historique (replaceState) pour garder des liens partageables.
     */
    async loadDataAndRender() {

      if (this.abort) this.abort.abort();
      this.abort = new AbortController();

      const scrollX = window.scrollX;
      const scrollY = window.scrollY;

      const url = this.buildAjaxUrl();

      try {
        const res = await fetch(url, {
          headers: { 'Accept': 'application/json' },
          signal: this.abort.signal,
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const payload = await res.json();
        this.render(payload);
        this.renderRecent(payload.recent);
        this.updateRecentPage(payload.recentPage || 1);

        window.scrollTo(scrollX, scrollY);

        const share = new URL(url);
        share.searchParams.delete('ajax');
        history.replaceState(null, '', share.toString());
      } catch (err) {
        if (err && err.name === 'AbortError') return; 
      }
    }

    // -----------------------------------
    // Popup HTML sécurisé pour une entreprise
    // -----------------------------------

    /**
     * Construit le markup de la popup (échappé) pour un enregistrement d’entreprise.
     * @param {Object} c - entrée normalisée (HOME_DATA.companies[i]).
     * @returns {string} HTML
     */
    companyToHTML(c) {
      const safeUrl = (u) => {
        try {
          return new URL(String(u), window.location.href).toString();
        } catch {
          return '';
        }
      };

      const formatPhone = (phone) => {
        if (!phone) return '';
        const digits = phone.replace(/[^+\d]/g, '');
        return digits ? `tel:${digits}` : '';
      };

      const container = document.createElement('div');
      container.className = 'popup';

      const addRow = (content, className) => {
        const row = document.createElement('div');
        row.className = 'row';
        if (className) row.classList.add(className);
        row.textContent = content;
        container.appendChild(row);
        return row;
      };

      const titleEl = document.createElement('h3');
      titleEl.style.margin = '0 0 6px 0';
      titleEl.style.fontSize = '16px';
      const titleLink = document.createElement('a');
      titleLink.textContent = c.name || '';
      const href = this.companyHref(c);
      if (href) {
        titleLink.href = href;
      } else {
        titleLink.tabIndex = -1;
        titleLink.style.cursor = 'default';
      }
      titleLink.style.textDecoration = 'none';
      titleLink.style.color = 'inherit';
      titleEl.appendChild(titleLink);
      container.appendChild(titleEl);

      if (c.typology) {
        const typEl = document.createElement('div');
        typEl.className = 'muted';
        typEl.style.fontSize = '12px';
        typEl.textContent = c.typology;
        container.appendChild(typEl);
      }

      const addrRow = document.createElement('div');
      addrRow.className = 'row';
      addrRow.style.margin = '6px 0';
      addrRow.textContent = [c.addr, c.cp, c.city].filter(Boolean).join(' ');
      container.appendChild(addrRow);

      if (c.phone) {
        const phoneRow = document.createElement('div');
        phoneRow.className = 'row';
        phoneRow.style.margin = '6px 0';
        const icon = document.createElement('span');
        icon.textContent = '📞 ';
        phoneRow.appendChild(icon);
        const link = document.createElement('a');
        link.href = formatPhone(c.phone) || '#';
        link.textContent = c.phone;
        link.rel = 'noopener noreferrer';
        link.target = '_blank';
        phoneRow.appendChild(link);
        container.appendChild(phoneRow);
      }

      if (c.email) {
        const emailRow = document.createElement('div');
        emailRow.className = 'row';
        emailRow.style.margin = '6px 0';
        const icon = document.createElement('span');
        icon.textContent = '✉️ ';
        emailRow.appendChild(icon);
        const link = document.createElement('a');
        link.href = `mailto:${c.email}`;
        link.textContent = c.email;
        link.rel = 'noopener noreferrer';
        link.target = '_blank';
        emailRow.appendChild(link);
        container.appendChild(emailRow);
      }

      if (c.website) {
        const siteRow = document.createElement('div');
        siteRow.className = 'row';
        siteRow.style.margin = '6px 0';
        const icon = document.createElement('span');
        icon.textContent = '🌐 ';
        siteRow.appendChild(icon);
        const link = document.createElement('a');
        const href = safeUrl(c.website);
        link.href = href || '#';
        link.className = 'company__url';
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = prettyUrl(c.website, 48);
        siteRow.appendChild(link);
        container.appendChild(siteRow);
      }

      if (c.notes) {
        const notesRow = document.createElement('div');
        notesRow.className = 'row muted';
        notesRow.style.margin = '6px 0';
        notesRow.textContent = c.notes;
        container.appendChild(notesRow);
      }

      const itineraryRow = document.createElement('div');
      itineraryRow.className = 'row';
      itineraryRow.style.margin = '6px 0';
      const itineraryLink = document.createElement('a');
      itineraryLink.href = itineraryHref(c);
      itineraryLink.target = '_blank';
      itineraryLink.rel = 'noopener noreferrer';
      itineraryLink.textContent = 'Itinéraire';
      itineraryRow.appendChild(itineraryLink);
      container.appendChild(itineraryRow);

      if (Array.isArray(c.contacts) && c.contacts.length > 0) {
        const contactsRow = document.createElement('div');
        contactsRow.className = 'row';
        contactsRow.style.margin = '6px 0';
        const strong = document.createElement('strong');
        strong.textContent = 'Contacts :';
        contactsRow.appendChild(strong);
        const list = document.createElement('ul');
        list.style.paddingLeft = '18px';
        list.style.margin = '4px 0';
        for (const ct of c.contacts) {
          const li = document.createElement('li');
          li.textContent = ct.name || '';
          if (ct.phone) {
            li.textContent += ` — 📞 ${ct.phone}`;
          }
        if (ct.email) {
          li.appendChild(document.createTextNode(` — ✉️ ${ct.email}`));
        }
          list.appendChild(li);
        }
        contactsRow.appendChild(list);
        container.appendChild(contactsRow);
      }

      return container;
    }

    companyHref(c) {
      const rawId = c?.id ?? c?.c_id ?? 0;
      const id = Number(rawId);
      if (!Number.isFinite(id) || id <= 0) {
        return '';
      }
      return `${this.baseUrl}index.php?route=/company&id=${id}`;
    }

    // -----------------------------------
    // Rendu CARTE (payload initial ou issu de l’AJAX)
    // -----------------------------------

    /**
     * Re-rend la couche de markers depuis un payload JSON.
     * - clear cluster → rebuild markers → addLayers
     * - ajuste la vue (fitBounds) sauf si focus explicite
     * - ouvre la popup de l’entreprise ciblée (c_id / focusId)
     * @param {Object} payload
     */
    render(payload) {
      const companies = Array.isArray(payload?.companies) ? payload.companies : [];
      const focusId   = payload?.focusId ? Number(payload.focusId) : 0;

      if (!this.map || !this.cluster) return;

      // Reset cluster + markers
      this.cluster.clearLayers();
      this.allMarkers.length = 0;

      // Bâtit les marqueurs à partir des entreprises géocodées
      for (const c of companies) {
        const lat = Number(c.lat), lng = Number(c.lng);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) continue;

        const rawId = c.id ?? c.c_id ?? 0;
        const id    = Number(rawId);
        if (!Number.isFinite(id) || id <= 0) continue;

        const marker = L.marker([lat, lng]).bindPopup(this.companyToHTML(c), {
          className: 'company-popup',
          maxWidth: Math.min(420, Math.floor(window.innerWidth * 0.9)),
        });

        marker.__company   = c;
        marker.__companyId = id;

        this.allMarkers.push(marker);
      }

      // Injecte dans le cluster
      this.cluster.addLayers(this.allMarkers);

      // Ajuste la vue (fitBounds) si pas de focus explicite
      if (!focusId && this.cluster.getLayers().length) {
        this.map.fitBounds(this.cluster.getBounds().pad(0.15));
      }

      // Focus éventuel : `Voir sur la carte` ouvre le popup ciblé
      if (focusId) {
        const target = this.allMarkers.find(m => m.__companyId === focusId);
        if (target) {
          if (!this.cluster.hasLayer(target)) this.cluster.addLayer(target);
          const { lat, lng } = target.getLatLng();
          this.map.setView([lat, lng], 17);
          setTimeout(() => target.openPopup(), 150);
        }
      }
    }

    // -----------------------------------
    // Rendu “Dernières entreprises” (tbody)
    // - Attend un tableau [{ c_id, c_name, c_city, c_postal_code, typology_name }, ...]
    // -----------------------------------

    /**
     * Met à jour le tableau des “Dernières entreprises” (tbody).
     * Fallback : rend une ligne unique “Aucune entreprise…” si liste vide.
     * @param {Array<Object>} recent
     */
    renderRecent(recent) {
      if (!this.recent.tbody) return;

      const rows = Array.isArray(recent) ? recent : [];
      if (rows.length === 0) {
        this.recent.tbody.replaceChildren();
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = 4;
        const empty = document.createElement('p');
        empty.className = 'muted home-latest__empty';
        empty.style.margin = '8px 0';
        empty.textContent = 'Aucune entreprise pour le moment.';
        td.appendChild(empty);
        tr.appendChild(td);
        this.recent.tbody.appendChild(tr);
        return;
      }

      const base = this.baseUrl;
      const fragment = document.createDocumentFragment();
      for (const c of rows) {
        const id = Number(c.c_id || 0);
        const name = c.c_name || '';
        const city = c.c_city || '';
        const cp = c.c_postal_code || '';
        const sect = c.typology_name || '';

        const homeHref = `${base}index.php?route=/home&c_id=${id}#map-section`;
        const ficheHref = `${base}index.php?route=/company&id=${id}`;

        const tr = document.createElement('tr');
        const tdName = document.createElement('td');
        tdName.dataset.label = 'Nom';
        tdName.textContent = name;
        tr.appendChild(tdName);

        const tdCity = document.createElement('td');
        tdCity.dataset.label = 'Ville';
        tdCity.style.textTransform = 'uppercase';
        tdCity.textContent = `${cp} ${city}`.trim();
        tr.appendChild(tdCity);

        const tdTypo = document.createElement('td');
        tdTypo.dataset.label = 'Typologie';
        tdTypo.style.textTransform = 'uppercase';
        tdTypo.textContent = sect;
        tr.appendChild(tdTypo);

        const tdActions = document.createElement('td');
        tdActions.dataset.label = 'Voir';
        const actions = document.createElement('div');
        actions.className = 'actions';
        const mapBtn = document.createElement('a');
        mapBtn.className = 'btn ghost small';
        mapBtn.href = homeHref;
        mapBtn.title = 'Voir sur la carte';
        mapBtn.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5Z"/></svg>';
        const mapSpan = document.createElement('span');
        mapSpan.textContent = 'Voir sur la carte';
        mapBtn.appendChild(mapSpan);
        actions.appendChild(mapBtn);

        const ficheBtn = document.createElement('a');
        ficheBtn.className = 'btn small';
        ficheBtn.href = ficheHref;
        ficheBtn.title = 'Ouvrir la fiche';
        ficheBtn.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M14 3h7v7h-2V6.41l-9.29 9.3-1.42-1.42 9.3-9.29H14V3ZM5 5h6v2H7v10h10v-4h2v6H5V5Z"/></svg>';
        const ficheSpan = document.createElement('span');
        ficheSpan.textContent = 'Fiche';
        ficheBtn.appendChild(ficheSpan);
        actions.appendChild(ficheBtn);

        tdActions.appendChild(actions);
        tr.appendChild(tdActions);
        fragment.appendChild(tr);
      }
      this.recent.tbody.replaceChildren(fragment);
    }

    updateRecentPage(page) {
      if (this.recentPageInput) {
        this.recentPageInput.value = page;
      }
    }
  }

  // Bootstrap contrôleur : instancie HomePage avec les éléments requis.
  new HomePage({ formEl, mapEl });
}
