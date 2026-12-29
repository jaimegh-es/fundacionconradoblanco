/**
 * Pantalla de edición de un libro.
 *
 *  1. Se sube el PDF (con barra de progreso) a la mediateca.
 *  2. La portada se genera en el navegador con la primera página del PDF, ya
 *     recortada a su tamaño real (sin sangrado ni marcas de corte), y se sube.
 *  3. Cada paso avisa en la ficha y en un aviso flotante.
 *  4. Se sugieren título, año y tipo según el nombre del archivo, y se avisa si
 *     el libro ya existe.
 */
(function () {
  'use strict';

  var cfg = window.fcbBook;
  var root = document.querySelector('[data-fcb-book]');
  if (!cfg || !root) {
    return;
  }
  var t = cfg.i18n;

  var drop = root.querySelector('[data-fcb-drop]');
  var fileInput = root.querySelector('#fcb-pdf-file');
  var pdfField = root.querySelector('#fcb_libro_pdf');
  var coverField = root.querySelector('#fcb_libro_cover_id');
  var coverBox = root.querySelector('[data-fcb-cover]');
  var coverImg = coverBox.querySelector('img');
  var coverText = root.querySelector('[data-fcb-cover-text]');
  var checkPdf = root.querySelector('[data-check="pdf"]');
  var checkCover = root.querySelector('[data-check="cover"]');
  var regenBtn = root.querySelector('[data-fcb-cover-regen]');
  var dupeBox = root.querySelector('[data-fcb-dupe]');
  var bar = root.querySelector('[data-fcb-bar]');
  var dropName = root.querySelector('[data-fcb-drop-name]');
  var dropMsg = root.querySelector('[data-fcb-drop-msg]');
  var fileName = root.querySelector('[data-fcb-file]');
  var groupSel = root.querySelector('#fcb_libro_group');
  var yearInput = root.querySelector('#fcb_libro_year');
  var titleInput = document.getElementById('title');

  var localFile = null;       // el PDF que se acaba de elegir (para sacar la portada sin descargarlo).
  var trim = cfg.trim || '';  // "x0 y0 x1 y1" en puntos, o ''.
  var uploading = false;
  var covering = false;
  var groupTouched = false;

  /* ---------- Título junto a la ficha ---------- */

  var titleWrap = document.getElementById('titlediv');
  var slot = root.querySelector('[data-fcb-title-slot]');
  if (titleWrap && slot) {
    slot.appendChild(titleWrap);
    document.body.classList.add('fcb-title-moved');
  }

  /* ---------- Aviso flotante ---------- */

  var toast = document.createElement('div');
  toast.className = 'fcb-toast';
  toast.setAttribute('role', 'status');
  toast.setAttribute('aria-live', 'polite');
  toast.hidden = true;
  document.body.appendChild(toast);
  var toastTimer;

  function say(type, msg, stay) {
    clearTimeout(toastTimer);
    toast.className = 'fcb-toast is-' + type;
    toast.textContent = msg;
    toast.hidden = false;
    if (!stay) {
      toastTimer = setTimeout(function () { toast.hidden = true; }, 6000);
    }
  }

  /* ---------- Estado de la ficha ---------- */

  function setDrop(state, msg) {
    drop.dataset.state = state;
    if (msg != null) { dropMsg.textContent = msg; }
  }

  function setCover(state, label) {
    coverBox.dataset.state = state;
    coverText.textContent = label;
    checkCover.className = state === 'ready' ? 'is-done' : (state === 'working' ? 'is-working' : (state === 'error' ? 'is-error' : ''));
  }

  function showCover(url) {
    if (url) {
      coverImg.src = url + (url.indexOf('?') === -1 ? '?' : '&') + 'v=' + Date.now();
      coverImg.hidden = false;
    }
  }

  function fmtMB(bytes) { return (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB'; }

  function post(action, data) {
    data.append('action', action);
    data.append('nonce', cfg.nonce);
    data.append('book_id', cfg.bookId);
    return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: data })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json.success) { throw new Error((json.data && json.data.message) || t.fail); }
        return json.data;
      });
  }

  /* ---------- Avisos de libro repetido ---------- */

  function showDupe(dupe) {
    if (!dupe) { dupeBox.hidden = true; return; }
    var p = dupeBox.querySelector('p');
    p.textContent = t.dupeText + ' «' + dupe.title + '». ';
    var a = document.createElement('a');
    a.href = dupe.edit_url;
    a.textContent = t.dupeOpen;
    p.appendChild(a);
    dupeBox.hidden = false;
  }

  var dupeTimer;
  if (titleInput) {
    titleInput.addEventListener('input', function () {
      clearTimeout(dupeTimer);
      dupeTimer = setTimeout(function () {
        var fd = new FormData();
        fd.append('title', titleInput.value);
        post('fcb_book_dupe_check', fd).then(function (d) { showDupe(d.duplicate); }).catch(function () {});
      }, 700);
    });
  }

  /* ---------- Portada: pdf.js ---------- */

  var pdfjsPromise = null;
  function loadPdfjs() {
    if (!pdfjsPromise) {
      pdfjsPromise = import(cfg.pdfjs).then(function (lib) {
        lib.GlobalWorkerOptions.workerSrc = cfg.pdfWorker;
        return lib;
      });
    }
    return pdfjsPromise;
  }

  /** Página recortada a la caja de corte, si la hay y es más pequeña que la página. */
  function geometry(page) {
    var v = page.view;
    var g = { width: v[2] - v[0], height: v[3] - v[1], dx: 0, dy: 0 };
    var p = trim ? trim.split(' ').map(Number) : null;
    if (!p || p.length !== 4 || page.rotate % 360 !== 0) { return g; }
    var inside = p[0] >= v[0] - 0.5 && p[1] >= v[1] - 0.5 && p[2] <= v[2] + 0.5 && p[3] <= v[3] + 0.5;
    var smaller = (p[0] - v[0]) > 2 || (v[2] - p[2]) > 2 || (p[1] - v[1]) > 2 || (v[3] - p[3]) > 2;
    if (inside && smaller) {
      g = { width: p[2] - p[0], height: p[3] - p[1], dx: p[0] - v[0], dy: v[3] - p[3] };
    }
    return g;
  }

  async function renderCover() {
    var pdfjs = await loadPdfjs();
    var source = { isEvalSupported: false, enableXfa: false };
    if (localFile) {
      source.data = new Uint8Array(await localFile.arrayBuffer());
    } else {
      source.url = pdfField.value;
    }
    var pdf = await pdfjs.getDocument(source).promise;
    var page = await pdf.getPage(1);
    var g = geometry(page);
    var scale = Math.min(2.5, 900 / g.width);
    var vp = page.getViewport({ scale: scale, offsetX: -g.dx * scale, offsetY: -g.dy * scale });
    var canvas = document.createElement('canvas');
    canvas.width = Math.floor(g.width * scale);
    canvas.height = Math.floor(g.height * scale);
    var ctx = canvas.getContext('2d', { alpha: false });
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    await page.render({ canvasContext: ctx, viewport: vp }).promise;

    var title = '';
    try { title = ((await pdf.getMetadata()).info || {}).Title || ''; } catch (e) { /* sin metadatos */ }
    pdf.destroy();

    var blob = await new Promise(function (resolve, reject) {
      canvas.toBlob(function (b) { b ? resolve(b) : reject(new Error('canvas')); }, 'image/jpeg', 0.86);
    });
    return { blob: blob, title: title };
  }

  async function makeCover() {
    if (covering || !pdfField.value) { return; }
    covering = true;
    setCover('working', t.covering);
    say('info', t.covering, true);
    try {
      var out = await renderCover();
      var fd = new FormData();
      fd.append('cover', out.blob, 'portada.jpg');
      var saved = await post('fcb_cover_upload', fd);
      coverField.value = saved.id;
      showCover(saved.url);
      setCover('ready', t.coverReady);
      say('ok', t.coverReady);
    } catch (err) {
      console.error('[portada]', err);
      setCover('error', t.coverFail);
      say('error', t.coverFail);
    }
    covering = false;
  }

  /* ---------- Subida del PDF ---------- */

  function suggest(s) {
    if (s.title && titleInput && !titleInput.value.trim()) {
      titleInput.value = s.title;
      titleInput.dispatchEvent(new Event('input', { bubbles: true }));
      titleInput.dispatchEvent(new Event('keyup', { bubbles: true }));
    }
    if (s.year && yearInput && !yearInput.value) { yearInput.value = s.year; }
    if (s.group && groupSel && !groupTouched) { groupSel.value = s.group; }
  }

  function upload(file) {
    if (uploading) { return; }
    if (!/\.pdf$/i.test(file.name) && file.type !== 'application/pdf') {
      say('error', t.notPdf);
      return;
    }
    if (cfg.maxUpload && file.size > cfg.maxUpload) {
      say('error', t.tooBig.replace('%1$s', fmtMB(file.size)).replace('%2$s', fmtMB(cfg.maxUpload)));
      return;
    }

    uploading = true;
    localFile = file;
    dropName.textContent = file.name;
    bar.style.width = '0%';
    setDrop('busy', t.uploading + ' 0 %');
    say('info', t.uploading, true);

    var fd = new FormData();
    fd.append('pdf', file, file.name);
    fd.append('action', 'fcb_book_upload_pdf');
    fd.append('nonce', cfg.nonce);
    fd.append('book_id', cfg.bookId);

    var xhr = new XMLHttpRequest();
    xhr.open('POST', cfg.ajax);
    xhr.withCredentials = true;
    xhr.upload.onprogress = function (e) {
      if (!e.lengthComputable) { return; }
      var pct = Math.round((e.loaded / e.total) * 100);
      bar.style.width = pct + '%';
      setDrop('busy', pct < 100 ? t.uploading + ' ' + pct + ' %' : t.processing);
    };
    xhr.onerror = function () { failUpload(t.fail); };
    xhr.onload = function () {
      var json;
      try { json = JSON.parse(xhr.responseText); } catch (e) { json = null; }
      if (!json || !json.success) {
        failUpload((json && json.data && json.data.message) || t.fail);
        return;
      }
      uploading = false;
      var d = json.data;
      pdfField.value = d.url;
      trim = d.trim || '';
      fileName.textContent = d.name;
      setDrop('done');
      checkPdf.className = 'is-done';
      regenBtn.hidden = false;
      say('ok', t.uploaded);
      suggest(d.suggest || {});
      showDupe(d.duplicate);
      makeCover();
    };
    xhr.send(fd);
  }

  function failUpload(message) {
    uploading = false;
    localFile = null;
    setDrop(pdfField.value ? 'done' : 'idle');
    say('error', message);
  }

  /* ---------- Eventos ---------- */

  root.querySelectorAll('[data-fcb-pick]').forEach(function (btn) {
    btn.addEventListener('click', function () { fileInput.click(); });
  });
  fileInput.addEventListener('change', function () {
    if (fileInput.files[0]) { upload(fileInput.files[0]); }
    fileInput.value = '';
  });
  ['dragenter', 'dragover'].forEach(function (name) {
    drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
  });
  ['dragleave', 'drop'].forEach(function (name) {
    drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
  });
  drop.addEventListener('drop', function (e) {
    var file = e.dataTransfer && e.dataTransfer.files[0];
    if (file) { upload(file); }
  });

  if (groupSel) { groupSel.addEventListener('change', function () { groupTouched = true; }); }

  regenBtn.addEventListener('click', makeCover);

  // Elegir una imagen de la mediateca como portada.
  var pickBtn = root.querySelector('[data-fcb-cover-media]');
  if (pickBtn && window.wp && wp.media) {
    pickBtn.addEventListener('click', function () {
      var frame = wp.media({ title: t.coverTitle, button: { text: t.useCover }, library: { type: 'image' }, multiple: false });
      frame.on('select', function () {
        var img = frame.state().get('selection').first().toJSON();
        coverField.value = img.id;
        showCover((img.sizes && img.sizes.medium ? img.sizes.medium.url : img.url));
        setCover('ready', t.coverReady);
      });
      frame.open();
    });
  }

  // No guardar a medias.
  var form = document.getElementById('post');
  if (form) {
    form.addEventListener('submit', function (e) {
      if (uploading || covering) {
        e.preventDefault();
        say('info', t.busy);
        var publish = document.getElementById('publish');
        if (publish) { publish.classList.remove('disabled'); }
        document.querySelectorAll('#publishing-action .spinner').forEach(function (s) { s.classList.remove('is-active'); });
      }
    });
  }
  window.addEventListener('beforeunload', function (e) {
    if (uploading) { e.preventDefault(); e.returnValue = t.leave; }
  });

  // Libro con PDF pero sin portada (p. ej. importado): se genera sola.
  if (pdfField.value && coverBox.dataset.state === 'empty') {
    makeCover();
  }
})();
