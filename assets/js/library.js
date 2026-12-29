/**
 * Biblioteca: buscador, grupos, orden y vista (cuadrícula/lista) sin recargar.
 * El HTML ya llega ordenado y agrupado desde el servidor (Revistas Charín,
 * Antologías Charín, Libros de Conrado, Otros libros); aquí solo se filtra.
 *
 * La búsqueda recorre TODA la biblioteca: cada pestaña muestra cuántos
 * resultados tiene, para que se vea dónde están. Los filtros viajan en la URL
 * (?q=, ?coleccion=, ?orden=).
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
  var emptyText = root.querySelector('[data-lib-empty-text]');
  var sections = Array.prototype.slice.call(list.querySelectorAll('.lib-group'));

  var items = Array.prototype.slice.call(list.querySelectorAll('.book')).map(function (el) {
    var section = el.closest('.lib-group');
    return {
      el: el,
      section: section,
      group: section.dataset.group,
      search: el.dataset.search || '',
      title: (el.querySelector('.book__title') || el).textContent.trim(),
      date: el.dataset.date || ''
    };
  });

  var names = {};
  chips.forEach(function (chip) { names[chip.dataset.coleccion] = chip.firstChild.textContent.trim(); });

  var state = { q: '', coleccion: 'all', orden: 'recent' };

  function normalize(text) {
    return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
  }

  function byTitle(a, b) {
    return a.title.localeCompare(b.title, 'es', { numeric: true, sensitivity: 'base' });
  }

  var sorters = {
    recent: function (a, b) { return a.date < b.date ? 1 : a.date > b.date ? -1 : byTitle(b, a); },
    oldest: function (a, b) { return a.date > b.date ? 1 : a.date < b.date ? -1 : byTitle(a, b); },
    az: byTitle
  };

  function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

  function render() {
    var words = normalize(state.q).split(' ').filter(Boolean);
    var matches = items.filter(function (item) {
      var hay = ' ' + item.search + ' ';
      // Los números se buscan enteros ("12" no encuentra "2012"); las palabras, por trozos.
      return words.every(function (w) { return /^\d+$/.test(w) ? hay.indexOf(' ' + w + ' ') !== -1 : hay.indexOf(w) !== -1; });
    });

    // Cuántos resultados tiene cada pestaña (con la búsqueda actual).
    var perGroup = {};
    matches.forEach(function (item) { perGroup[item.group] = (perGroup[item.group] || 0) + 1; });
    chips.forEach(function (chip) {
      var key = chip.dataset.coleccion;
      var n = key === 'all' ? matches.length : (perGroup[key] || 0);
      chip.querySelector('[data-count]').textContent = n;
      chip.classList.toggle('is-empty', n === 0);
    });

    var shown = matches.filter(function (item) { return state.coleccion === 'all' || item.group === state.coleccion; });
    var shownSet = new Set(shown);

    // Orden dentro de cada grupo y visibilidad.
    var sorter = sorters[state.orden];
    sections.forEach(function (section) {
      var grid = section.querySelector('.lib-group__grid');
      var inGroup = items.filter(function (item) { return item.section === section; }).sort(sorter);
      inGroup.forEach(function (item) {
        item.el.hidden = !shownSet.has(item);
        grid.appendChild(item.el);
      });
      var visible = inGroup.filter(function (item) { return shownSet.has(item); }).length;
      section.hidden = visible === 0;
      var title = section.querySelector('.lib-group__title');
      var badge = title.querySelector('span');
      if (!badge) { badge = document.createElement('span'); title.appendChild(badge); }
      badge.textContent = visible;
    });

    // Mensajes.
    var searching = words.length > 0;
    if (countEl) {
      countEl.textContent = searching ? plural(matches.length, 'resultado', 'resultados') + ' en toda la biblioteca' : '';
    }
    if (emptyEl) {
      emptyEl.hidden = shown.length > 0;
      if (!emptyEl.hidden && emptyText) {
        if (matches.length) {
          var groupName = names[state.coleccion] || '';
          emptyText.textContent = 'No hay resultados en «' + groupName + '», pero hay ' + plural(matches.length, 'resultado', 'resultados') + ' en otras secciones.';
        } else {
          emptyText.textContent = 'No encontramos nada para «' + state.q + '».';
        }
      }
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

  render();
})();
