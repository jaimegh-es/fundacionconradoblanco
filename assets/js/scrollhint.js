/**
 * Avisa de que una fila se desliza de lado (móvil): sombra en el borde con más
 * contenido y una flecha verde fina animada que desaparece al primer deslizamiento.
 */
(function () {
  'use strict';

  var SELECTOR = '.books-row, .tv-grid, .fb-track, .lib-chips';
  var BLEED = '.books-row, .tv-grid, .fb-track';
  var ARROW = '<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M4 12h16M14 6l6 6-6 6"/></svg>';

  document.querySelectorAll(SELECTOR).forEach(function (el) {
    var wrap = document.createElement('div');
    wrap.className = 'scroll-hint' + (el.matches(BLEED) ? ' scroll-hint--bleed' : '');
    el.parentNode.insertBefore(wrap, el);
    wrap.appendChild(el);

    var arrow = document.createElement('span');
    arrow.className = 'scroll-hint__arrow';
    arrow.setAttribute('aria-hidden', 'true');
    arrow.innerHTML = ARROW;
    wrap.appendChild(arrow);

    var moved = false;
    function update() {
      var max = el.scrollWidth - el.clientWidth;
      var x = el.scrollLeft;
      if (x > 12) { moved = true; }
      wrap.classList.toggle('can-left', max > 4 && x > 4);
      wrap.classList.toggle('can-right', max > 4 && x < max - 4);
      wrap.classList.toggle('show-arrow', max > 4 && !moved && x < max - 4);
    }

    el.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    window.addEventListener('load', update);
    if (window.ResizeObserver) { new ResizeObserver(update).observe(el); }
    update();
  });
})();
