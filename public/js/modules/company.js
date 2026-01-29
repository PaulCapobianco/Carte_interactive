// site_carte_interactive_refacto/public/js/modules/company.js
//
// Initialisation de la carte sur la fiche entreprise.
// Utilise Leaflet pour afficher la position géographique de l’entreprise
// à partir des coordonnées passées en data-attributes sur #company-map.
//
// Ce module est conçu pour être appelé une fois la page de fiche entreprise chargée
// (ex. depuis main.js), et ne fait rien si la carte ou les coordonnées ne sont pas disponibles.

export function initCompany() {
  // Élément DOM cible qui doit contenir la carte Leaflet.
  // On considère ici que les attributs data-lat / data-lng / data-title / data-address
  // sont posés côté serveur sur ce même élément.
  const el = document.getElementById('company-map');
  if (!el) return; // aucune carte à initialiser si l’élément est absent

  // Récupération et conversion des coordonnées depuis les data-attributes.
  // On force un parseFloat pour éviter tout type inattendu.
  const lat = parseFloat(el.dataset.lat || '');
  const lng = parseFloat(el.dataset.lng || '');
  // On ne va pas plus loin si les coordonnées sont invalides
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

  // Sécurise le chargement : Leaflet doit être présent dans la page.
  // Si le script CDN ne s’est pas chargé, on affiche un message explicite
  // dans le conteneur plutôt que de planter en silence.
  if (typeof L === 'undefined') {
    el.textContent = '';
    const err = document.createElement('div');
    err.className = 'company-map-error';
    err.textContent = 'La carte n’a pas pu se charger (CDN bloqué ?). Vérifie l’accès à unpkg.com.';
    el.appendChild(err);
    return;
  }

  // Correction visuelle Leaflet : agrandit légèrement les tuiles
  // pour éviter les “coutures” visibles entre les carreaux
  // (bug visuel récurrent sur certains zooms / écrans).
  // On protège le patch avec un flag __patchedForSeams pour ne pas
  // réécraser _initTile plusieurs fois si initCompany est rappelée.
  if (L.GridLayer && !L.GridLayer.prototype.__patchedForSeams) {
    const _init = L.GridLayer.prototype._initTile;
    L.GridLayer.prototype._initTile = function (tile) {
      _init.call(this, tile);
      const s = this.getTileSize();
      tile.style.width  = (s.x + 1) + 'px';
      tile.style.height = (s.y + 1) + 'px';
    };
    L.GridLayer.prototype.__patchedForSeams = true;
  }

  // Initialisation de la carte centrée sur les coordonnées de l’entreprise.
  // Le zoom 15 correspond à un niveau "quartier" suffisamment détaillé.
  const map = L.map(el).setView([lat, lng], 15);

  // Couche de tuiles OpenStreetMap.
  // - maxZoom 19 pour laisser l’utilisateur zoomer assez près
  // - detectRetina à false pour garder un comportement plus prévisible
  // - crossOrigin true pour éviter certains warnings / problèmes de CORS.
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    detectRetina: false,
    crossOrigin: true
  }).addTo(map);

  // Contenu de la popup du marqueur :
  // - title : nom de l’entreprise
  // - addr  : adresse complète
  // On filtre les valeurs vides et on les assemble avec un <br>.
  const title = el.dataset.title   || '';
  const addr  = el.dataset.address || '';
  const popupContainer = document.createElement('div');
  if (title) {
    const titleEl = document.createElement('strong');
    titleEl.textContent = title;
    popupContainer.appendChild(titleEl);
  }
  if (addr) {
    if (title) popupContainer.appendChild(document.createElement('br'));
    const addrEl = document.createElement('div');
    addrEl.textContent = addr;
    popupContainer.appendChild(addrEl);
  }

  const marker = L.marker([lat, lng]).addTo(map);
  if (popupContainer.childNodes.length) {
    marker.bindPopup(popupContainer).openPopup();
  }
}
