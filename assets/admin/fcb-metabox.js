/**
 * Selector de la mediateca para los campos de URL del metabox de libros.
 */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-fcb-media]');
    if (!btn || !window.wp || !wp.media) {
      return;
    }
    e.preventDefault();

    var input = document.querySelector(btn.getAttribute('data-fcb-media'));
    var frame = wp.media({
      title: btn.textContent.trim(),
      button: { text: 'Usar este archivo' },
      library: { type: btn.getAttribute('data-fcb-media-type') || '' },
      multiple: false
    });

    frame.on('select', function () {
      var file = frame.state().get('selection').first().toJSON();
      if (input && file.url) {
        input.value = file.url;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
    frame.open();
  });
})();
