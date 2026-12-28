/**
 * Fundación TV: reproductor de YouTube integrado (youtube-nocookie) en una
 * ventana propia. Sin JavaScript, cada carátula sigue siendo un enlace a YouTube.
 */
(function () {
  'use strict';

  var modal = document.querySelector('[data-tv-modal]');
  var grid = document.querySelector('[data-tv-grid]');
  if (!modal || !grid) {
    return;
  }

  // El modal sale de la sección y cuelga del body: así el oscurecido cubre también
  // la cabecera y el pie (dentro de .section quedaba atrapado bajo ellos).
  document.body.appendChild(modal);

  var frame = modal.querySelector('[data-tv-frame]');
  var titleEl = modal.querySelector('[data-tv-title]');
  var cards = Array.prototype.slice.call(grid.querySelectorAll('.tv-card'));
  var current = -1;
  var lastFocus = null;

  function open(index) {
    var card = cards[index];
    if (!card) {
      return;
    }
    current = index;

    var iframe = document.createElement('iframe');
    iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(card.dataset.tvId) +
      '?autoplay=1&rel=0&modestbranding=1&playsinline=1';
    iframe.title = card.dataset.tvTitle;
    iframe.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
    iframe.allowFullscreen = true;
    iframe.referrerPolicy = 'strict-origin-when-cross-origin';
    frame.replaceChildren(iframe);

    titleEl.textContent = card.dataset.tvTitle;
    modal.querySelector('[data-tv-prev]').disabled = index === 0;
    modal.querySelector('[data-tv-next]').disabled = index === cards.length - 1;

    if (modal.hidden) {
      lastFocus = document.activeElement;
      modal.hidden = false;
      document.documentElement.classList.add('tv-open');
      requestAnimationFrame(function () { modal.classList.add('is-open'); });
      modal.querySelector('.tv-modal__close').focus();
    }
  }

  function close() {
    modal.classList.remove('is-open');
    document.documentElement.classList.remove('tv-open');
    frame.replaceChildren(); // detiene la reproducción
    setTimeout(function () { modal.hidden = true; }, 200);
    if (lastFocus && lastFocus.focus) {
      lastFocus.focus();
    }
  }

  grid.addEventListener('click', function (e) {
    var card = e.target.closest('.tv-card');
    if (!card || e.metaKey || e.ctrlKey || e.shiftKey) {
      return;
    }
    e.preventDefault();
    open(cards.indexOf(card));
  });

  modal.addEventListener('click', function (e) {
    if (e.target.closest('[data-tv-close]')) {
      close();
    } else if (e.target.closest('[data-tv-prev]')) {
      open(current - 1);
    } else if (e.target.closest('[data-tv-next]')) {
      open(current + 1);
    }
  });

  document.addEventListener('keydown', function (e) {
    if (modal.hidden) {
      return;
    }
    if (e.key === 'Escape') {
      close();
    } else if (e.key === 'ArrowLeft' && current > 0) {
      open(current - 1);
    } else if (e.key === 'ArrowRight' && current < cards.length - 1) {
      open(current + 1);
    } else if (e.key === 'Tab') {
      // El foco se queda dentro de la ventana (el iframe gestiona el suyo).
      var focusables = modal.querySelectorAll('button:not([disabled])');
      var first = focusables[0];
      var last = focusables[focusables.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }
  });

  var more = document.querySelector('[data-tv-more]');
  if (more) {
    more.addEventListener('click', function () {
      grid.querySelectorAll('.is-extra').forEach(function (card) { card.hidden = false; });
      more.parentNode.remove();
    });
  }
})();
