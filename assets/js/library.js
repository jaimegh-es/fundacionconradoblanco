/**
 * Biblioteca: búsqueda, colecciones, orden y vista (cuadrícula/lista) sin recargar.
 * El HTML ya llega ordenado y agrupado por año desde el servidor; aquí solo se
 * reorganiza. Los filtros viajan en la URL (?q=, ?coleccion=, ?orden=).
 */
(function () {
  'use strict';

  var root = document.querySelector('[data-library]');
  if (!root) {
    return;
  }

  var list = root.querySelector('[data-lib-list]');
  var searchInput = root.querySelector('#lib-search');
  var sortSelect = root.querySelector('#lib-sort');
  var chips = Array.prototype.slice.call(root.querySelectorAll('.lib-chip'));
  var viewButtons = Array.prototype.slice.call(root.querySelectorAll('.lib-view button'));
  var countEl = root.querySelector('[data-lib-count]');
  var emptyEl = root.querySelector('[data-lib-empty]');
  var noYear = (list.querySelector('[data-year-group="0"] .lib-year__title') || {}).textContent || 'Sin fecha';

  var items = Array.prototype.slice.call(list.querySelectorAll('.book')).map(function (el) {
    return {
      el: el,
      search: el.dataset.search || '',
      title: (el.querySelector('.book__title') || el).textContent.trim(),
      year: parseInt(el.dataset.year, 10) || 0,
      date: el.dataset.date || '',
      cats: (el.dataset.cats || '').split(' ').filter(Boolean)
    };
  });

  var state = { q: '', coleccion: 'all', orden: 'recent' };

  function normalize(text) {
    return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
  }

  function byTitle(a, b) {
    return a.title.localeCompare(b.title, 'es', { numeric: true, sensitivity: 'base' });
  }

  var sorters = {
    recent: function (a, b) { return a.date < b.date ? 1 : a.date > b.date ? -1 : byTitle(a, b); },
    oldest: function (a, b) { return a.date > b.date ? 1 : a.date < b.date ? -1 : byTitle(a, b); },
    az: byTitle
  };

  function render() {
    var q = normalize(state.q);
    var visible = items.filter(function (item) {
      return (!q || item.search.indexOf(q) !== -1) &&
        (state.coleccion === 'all' || item.cats.indexOf(state.coleccion) !== -1);
    });
    visible.sort(sorters[state.orden]);

    var shown = new Set(visible);
    items.forEach(function (item) { item.el.hidden = !shown.has(item); });

    // Reagrupar: por año salvo en A–Z, que va en una sola lista.
    var groups = [];
    visible.forEach(function (item) {
      var key = state.orden === 'az' ? 'all' : String(item.year);
      var last = groups[groups.length - 1];
      if (!last || last.key !== key) {
        last = { key: key, items: [] };
        groups.push(last);
      }
      last.items.push(item);
    });

    var frag = document.createDocumentFragment();
    groups.forEach(function (group) {
      var section = document.createElement('section');
      section.className = 'lib-year';
      if (group.key !== 'all') {
        var h = document.createElement('h2');
        h.className = 'lib-year__title';
        h.textContent = group.key === '0' ? noYear : group.key;
        section.appendChild(h);
      }
      var grid = document.createElement('div');
      grid.className = 'lib-year__grid';
      group.items.forEach(function (item) { grid.appendChild(item.el); });
      section.appendChild(grid);
      frag.appendChild(section);
    });

    // Los ocultos se aparcan en un contenedor oculto para conservar sus nodos.
    var parking = list.querySelector('.lib-parking');
    if (!parking) {
      parking = document.createElement('div');
      parking.className = 'lib-parking';
      parking.hidden = true;
    }
    items.forEach(function (item) { if (!shown.has(item)) { parking.appendChild(item.el); } });

    list.replaceChildren(frag, parking);

    if (emptyEl) { emptyEl.hidden = visible.length > 0; }
    if (countEl) {
      var filtered = q || state.coleccion !== 'all';
      countEl.textContent = filtered
        ? visible.length + (visible.length === 1 ? ' publicación' : ' publicaciones')
        : '';
    }
    syncUrl();
  }

  function syncUrl() {
    var params = new URLSearchParams();
    if (state.q) { params.set('q', state.q); }
    if (state.coleccion !== 'all') { params.set('coleccion', state.coleccion); }
    if (state.orden !== 'recent') { params.set('orden', state.orden); }
    var qs = params.toString();
    history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
  }

  function setCollection(slug) {
    state.coleccion = chips.some(function (c) { return c.dataset.coleccion === slug; }) ? slug : 'all';
    chips.forEach(function (chip) {
      chip.setAttribute('aria-pressed', chip.dataset.coleccion === state.coleccion ? 'true' : 'false');
    });
  }

  function setView(view) {
    list.dataset.view = view;
    viewButtons.forEach(function (btn) {
      btn.setAttribute('aria-pressed', btn.dataset.view === view ? 'true' : 'false');
    });
    try { localStorage.setItem('fcb-lib-view', view); } catch (e) { /* sin almacenamiento */ }
  }

  // Estado inicial: URL > vista guardada > predeterminada de la página.
  var params = new URLSearchParams(window.location.search);
  state.q = params.get('q') || '';
  state.orden = sorters[params.get('orden')] ? params.get('orden') : 'recent';
  searchInput.value = state.q;
  sortSelect.value = state.orden;
  setCollection(params.get('coleccion') || 'all');

  var savedView = null;
  try { savedView = localStorage.getItem('fcb-lib-view'); } catch (e) { /* idem */ }
  setView(savedView === 'grid' || savedView === 'list' ? savedView : root.dataset.defaultView);

  var typing;
  searchInput.addEventListener('input', function () {
    clearTimeout(typing);
    typing = setTimeout(function () { state.q = searchInput.value.trim(); render(); }, 120);
  });
  sortSelect.addEventListener('change', function () { state.orden = sortSelect.value; render(); });
  chips.forEach(function (chip) {
    chip.addEventListener('click', function () { setCollection(chip.dataset.coleccion); render(); });
  });
  viewButtons.forEach(function (btn) {
    btn.addEventListener('click', function () { setView(btn.dataset.view); });
  });

  var reset = root.querySelector('[data-lib-reset]');
  if (reset) {
    reset.addEventListener('click', function () {
      state.q = '';
      searchInput.value = '';
      setCollection('all');
      render();
    });
  }

  if (state.q || state.coleccion !== 'all' || state.orden !== 'recent') {
    render();
  }
})();
