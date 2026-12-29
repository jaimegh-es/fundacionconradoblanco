/**
 * Visor de libros de la Fundación.
 *
 * PDF.js (autoalojado) convierte las páginas del PDF en imágenes bajo demanda y
 * StPageFlip las pasa como un libro. Escritorio: doble página; móvil: una página
 * con deslizamiento. Sin dependencias externas ni plugins.
 */
const root = document.getElementById('reader');

if (root) {
  start(root).catch(function (err) {
    console.error('[reader]', err);
    showError();
  });
}

function $(id) { return document.getElementById(id); }

function showError(message) {
  $('loading').hidden = true;
  if (message) { $('error-text').textContent = message; }
  $('error').hidden = false;
}

async function start(root) {
  const cfg = root.dataset;
  const stage = $('stage');
  const bookEl = $('book');
  const slider = $('slider');
  const info = $('pageinfo');
  const prevBtn = $('prev');
  const nextBtn = $('next');
  const dpr = Math.min(window.devicePixelRatio || 1, 2.5);

  if (!cfg.pdf) { showError(); return; }
  if (!window.St || !window.St.PageFlip) { showError(); return; }

  /* ---------- Cargar el PDF ---------- */
  const pdfjs = await import(cfg.pdfjs);
  pdfjs.GlobalWorkerOptions.workerSrc = cfg.worker;

  const task = pdfjs.getDocument({
    url: cfg.pdf,
    isEvalSupported: false,   // sin eval: una superficie de ataque menos
    enableXfa: false,
    disableAutoFetch: true,   // solo se descargan las páginas que se leen
    disableStream: false
  });
  task.onProgress = function (p) {
    if (p.total) { $('loading-bar').style.width = Math.min(90, (p.loaded / p.total) * 90) + '%'; }
  };

  let pdf;
  try {
    pdf = await task.promise;
  } catch (err) {
    console.error(err);
    showError();
    return;
  }

  const total = pdf.numPages;
  // Los PDF de imprenta traen sangrado y marcas de corte fuera de la página real
  // (TrimBox): pdf.js las pinta, así que se recorta a esa caja (la lee el servidor).
  const trim = (cfg.trim || '').split(' ').map(Number);

  function geometry(page) {
    const v = page.view;
    const full = { width: v[2] - v[0], height: v[3] - v[1], dx: 0, dy: 0 };
    if (trim.length !== 4 || trim.some(isNaN) || page.rotate % 360 !== 0) { return full; }
    const inside = trim[0] >= v[0] - 0.5 && trim[1] >= v[1] - 0.5 && trim[2] <= v[2] + 0.5 && trim[3] <= v[3] + 0.5;
    const smaller = (trim[0] - v[0]) > 2 || (v[2] - trim[2]) > 2 || (trim[1] - v[1]) > 2 || (v[3] - trim[3]) > 2;
    return (inside && smaller)
      ? { width: trim[2] - trim[0], height: trim[3] - trim[1], dx: trim[0] - v[0], dy: v[3] - trim[3] }
      : full;
  }

  const first = await pdf.getPage(1);
  const g1 = geometry(first);
  const ratio = g1.width / g1.height; // ancho / alto de una página

  /* ---------- Páginas (vacías: se pintan al acercarse) ---------- */
  const pageEls = [];
  for (let n = 1; n <= total; n++) {
    const el = document.createElement('div');
    el.className = 'page';
    el.dataset.density = (n === 1 || n === total) ? 'hard' : 'soft';
    el.innerHTML = '<div class="page__inner"><img alt="" draggable="false" decoding="async"><span class="page__num"></span></div>';
    el.querySelector('.page__num').textContent = n;
    el.querySelector('img').alt = 'Página ' + n;
    pageEls.push(el);
    bookEl.appendChild(el);
  }

  const baseW = 800;
  const flip = new window.St.PageFlip(bookEl, {
    width: baseW,
    height: Math.round(baseW / ratio),
    size: 'stretch',
    minWidth: 300,
    maxWidth: 2200,
    minHeight: Math.round(300 / ratio),
    maxHeight: 3000,
    showCover: true,
    usePortrait: true,
    mobileScrollSupport: false,
    maxShadowOpacity: 0.45,
    flippingTime: 750,
    swipeDistance: 24,
    clickEventForward: true,
    useMouseEvents: true,
    showPageCorners: true,
    autoSize: true,
    drawShadow: true
  });
  flip.loadFromHTML(pageEls);

  /* ---------- Render bajo demanda ---------- */
  const urls = new Map();      // n -> blob URL
  const pending = new Map();   // n -> Promise
  let queue = Promise.resolve();

  function targetWidth() {
    // Ancho en píxeles de una página tal como se verá.
    const portrait = flip.getOrientation() === 'portrait';
    const w = Math.min(stage.clientWidth / (portrait ? 1 : 2), stage.clientHeight * ratio);
    return Math.max(500, Math.min(1800, Math.round(w * dpr * 1.1)));
  }

  async function paint(n, width, asBlob) {
    const page = await pdf.getPage(n);
    const g = geometry(page);
    const scale = width / g.width;
    const vp = page.getViewport({ scale: scale, offsetX: -g.dx * scale, offsetY: -g.dy * scale });
    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(g.width * scale);
    canvas.height = Math.floor(g.height * scale);
    const ctx = canvas.getContext('2d', { alpha: false });
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    await page.render({ canvasContext: ctx, viewport: vp }).promise;
    page.cleanup();
    if (!asBlob) { return canvas; }
    const blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', 0.86); });
    canvas.width = canvas.height = 0;
    return URL.createObjectURL(blob);
  }

  function ensure(n) {
    if (n < 1 || n > total || urls.has(n)) { return pending.get(n) || Promise.resolve(); }
    if (pending.has(n)) { return pending.get(n); }
    const job = queue.then(function () {
      if (urls.has(n)) { return; }
      return paint(n, targetWidth(), true).then(function (url) {
        urls.set(n, url);
        const img = pageEls[n - 1].querySelector('img');
        img.src = url;
        pageEls[n - 1].classList.add('is-ready');
      });
    }).catch(function (err) {
      console.warn('[reader] página ' + n, err);
    }).then(function () { pending.delete(n); });
    pending.set(n, job);
    queue = job;
    return job;
  }

  function evict(center) {
    urls.forEach(function (url, n) {
      if (Math.abs(n - 1 - center) > 14) {
        URL.revokeObjectURL(url);
        urls.delete(n);
        const el = pageEls[n - 1];
        el.querySelector('img').removeAttribute('src');
        el.classList.remove('is-ready');
      }
    });
  }

  function warm(index) {
    // Primero lo visible, después los vecinos.
    const order = [index, index + 1, index - 1, index + 2, index + 3, index - 2, index + 4, index + 5];
    order.forEach(function (i) { ensure(i + 1); });
    evict(index);
  }

  /* ---------- Estado e interfaz ---------- */
  let index = 0;

  function label(i) {
    const portrait = flip.getOrientation() === 'portrait';
    if (portrait || i === 0 || i >= total - 1 && total % 2 === 0) {
      return (i + 1) + ' / ' + total;
    }
    const a = i % 2 === 1 ? i : i - 1;
    const b = Math.min(a + 1, total - 1);
    return (a + 1) + '–' + (b + 1) + ' / ' + total;
  }

  // Con la tapa (o la contraportada) sola, el libro se desplaza para quedar centrado.
  function centerBook(i) {
    let shift = 0;
    if (flip.getOrientation() !== 'portrait') {
      const half = pageEls[0].offsetWidth / 2; // media página
      if (i === 0) { shift = -half; }
      else if (i >= total - 1 && total % 2 === 0) { shift = half; }
    }
    bookEl.style.transform = shift ? 'translateX(' + Math.round(shift) + 'px)' : '';
  }

  function sync(i) {
    index = Math.max(0, Math.min(total - 1, i));
    centerBook(index);
    slider.value = index + 1;
    info.textContent = label(index);
    prevBtn.disabled = index <= 0;
    nextBtn.disabled = index >= total - 1;
    const visibleFrom = flip.getOrientation() === 'portrait' || index === 0 ? index : (index % 2 === 1 ? index : index - 1);
    history.replaceState(null, '', '#p=' + (visibleFrom + 1));
    try { localStorage.setItem('fcb-book-' + cfg.bookId, String(visibleFrom + 1)); } catch (e) { /* sin almacenamiento */ }
    warm(index);
    if (!$('zoom').hidden) { renderZoom(); }
  }

  slider.max = total;
  slider.disabled = false;
  slider.addEventListener('input', function () {
    flip.turnToPage(Number(slider.value) - 1);
    sync(Number(slider.value) - 1);
  });
  prevBtn.addEventListener('click', function () { flip.flipPrev(); });
  nextBtn.addEventListener('click', function () { flip.flipNext(); });

  // Pantallas táctiles: StPageFlip solo reacciona al arrastre, así que un toque
  // en la mitad derecha / izquierda del libro pasa o retrocede una página.
  let tap = null;
  bookEl.addEventListener('touchstart', function (e) {
    const t = e.touches[0];
    tap = e.touches.length === 1 ? { x: t.clientX, y: t.clientY, at: Date.now(), page: flip.getCurrentPageIndex() } : null;
  }, { passive: true });
  bookEl.addEventListener('touchend', function (e) {
    const start = tap;
    tap = null;
    if (!start || !$('zoom').hidden) { return; }
    const t = e.changedTouches[0];
    if (Math.abs(t.clientX - start.x) > 10 || Math.abs(t.clientY - start.y) > 10 || Date.now() - start.at > 450) { return; }
    const rect = bookEl.getBoundingClientRect();
    const forward = t.clientX > rect.left + rect.width / 2;
    setTimeout(function () { // si la librería ya lo ha pasado por su cuenta, no se repite
      if (flip.getState() === 'read' && flip.getCurrentPageIndex() === start.page) {
        if (forward) { flip.flipNext(); } else { flip.flipPrev(); }
      }
    }, 140);
  }, { passive: true });

  flip.on('flip', function (e) { sync(e.data); });
  flip.on('changeOrientation', function () { sync(flip.getCurrentPageIndex()); });

  // Página inicial: #p=N > nada. (Si hay una guardada, se ofrece continuar.)
  const hash = /#p=(\d+)/.exec(window.location.hash);
  let start = hash ? Math.max(0, Math.min(total - 1, parseInt(hash[1], 10) - 1)) : 0;
  let saved = 0;
  try { saved = parseInt(localStorage.getItem('fcb-book-' + cfg.bookId), 10) || 0; } catch (e) { /* idem */ }

  await ensure(start + 1);
  $('loading-bar').style.width = '100%';
  $('loading').classList.add('is-done');
  setTimeout(function () { $('loading').hidden = true; }, 400);

  if (start > 0) { flip.turnToPage(start); }
  sync(start);
  stage.classList.add('is-ready');

  /* ---------- Pista de la primera visita: flecha sobre la página ---------- */
  const hint = $('hint');
  let hintSeen = false;
  try { hintSeen = localStorage.getItem('fcb-reader-hint') === '1'; } catch (e) { /* sin almacenamiento */ }
  if (hint && !hintSeen && start === 0) {
    const block = bookEl.querySelector('.stf__block') || bookEl;
    const rect = block.getBoundingClientRect();
    const host = stage.getBoundingClientRect();
    const portrait = flip.getOrientation() === 'portrait';
    // Borde derecho de la tapa, ya centrada (se calcula sin esperar a la animación).
    const coverRight = portrait
      ? rect.right - host.left
      : (rect.left - host.left) + rect.width / 2 + pageEls[0].offsetWidth / 2;
    hint.style.left = (coverRight - 18) + 'px';
    hint.style.top = (rect.top - host.top + rect.height / 2) + 'px';
    hint.hidden = false;
    // Desaparece al pasar la primera página (por gesto, clic, teclado o botones) y no vuelve.
    const hideHint = function () {
      if (hint.hidden) { return; }
      hint.hidden = true;
      try { localStorage.setItem('fcb-reader-hint', '1'); } catch (e) { /* idem */ }
    };
    flip.on('flip', hideHint);
    flip.on('changeState', function (e) { if (e.data === 'user_fold' || e.data === 'flipping') { hideHint(); } });
  }

  if (!hash && saved > 2 && saved < total) {
    const box = $('resume');
    box.querySelector('span').textContent = 'Te quedaste en la página ' + saved;
    box.hidden = false;
    box.addEventListener('click', function (e) {
      const choice = e.target.closest('[data-resume]');
      if (!choice) { return; }
      if (choice.dataset.resume === 'yes') {
        flip.turnToPage(saved - 1);
        sync(saved - 1);
      }
      box.hidden = true;
    });
    setTimeout(function () { box.hidden = true; }, 9000);
  }

  /* ---------- Teclado ---------- */
  document.addEventListener('keydown', function (e) {
    if (e.target.matches('input[type="range"]') && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) { return; }
    if (!$('zoom').hidden && e.key === 'Escape') { closeZoom(); return; }
    switch (e.key) {
      case 'ArrowRight': case 'PageDown': flip.flipNext(); break;
      case 'ArrowLeft': case 'PageUp': flip.flipPrev(); break;
      case 'Home': flip.turnToPage(0); sync(0); break;
      case 'End': flip.turnToPage(total - 1); sync(total - 1); break;
      case 'f': case 'F': toggleFullscreen(); break;
      case 'z': case 'Z': case '+': if ($('zoom').hidden) { openZoom(); } else { setZoom(zoomScale + 0.25); } break;
      case '-': if (!$('zoom').hidden) { setZoom(zoomScale - 0.25); } break;
      default: return;
    }
  });

  /* ---------- Pantalla completa ---------- */
  const fsBtn = root.querySelector('[data-act="fullscreen"]');
  const canFs = !!(root.requestFullscreen || root.webkitRequestFullscreen);
  if (fsBtn && canFs) { fsBtn.hidden = false; }
  function toggleFullscreen() {
    if (!canFs) { return; }
    if (document.fullscreenElement || document.webkitFullscreenElement) {
      (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    } else {
      (root.requestFullscreen || root.webkitRequestFullscreen).call(root);
    }
  }

  /* ---------- Compartir ---------- */
  function toast(text) {
    const el = $('toast');
    el.textContent = text;
    el.hidden = false;
    clearTimeout(toast.t);
    toast.t = setTimeout(function () { el.hidden = true; }, 2200);
  }
  async function share() {
    const url = cfg.shareUrl;
    if (navigator.share) {
      try { await navigator.share({ title: cfg.title, url: url }); } catch (e) { /* cancelado */ }
      return;
    }
    try {
      await navigator.clipboard.writeText(url);
      toast('Enlace copiado');
    } catch (e) {
      window.prompt('Copia el enlace:', url);
    }
  }

  /* ---------- Ampliar la página (dentro de la interfaz de lectura) ---------- */
  const zoomEl = $('zoom');
  const scroller = $('zoom-scroller');
  const zoomPages = $('zoom-pages');
  const zoomLevel = $('zoom-level');
  const ZOOM_MIN = 1.25;
  const ZOOM_MAX = 2.5;
  let zoomScale = 1.5;
  let zoomUrls = [];
  let zoomToken = 0;

  function applyZoom() {
    zoomPages.style.setProperty('--zoom', zoomScale);
    zoomLevel.textContent = Math.round(zoomScale * 100) + '%';
    zoomEl.querySelector('[data-zoom="out"]').disabled = zoomScale <= ZOOM_MIN;
    zoomEl.querySelector('[data-zoom="in"]').disabled = zoomScale >= ZOOM_MAX;
  }

  function currentSpread() {
    const portrait = flip.getOrientation() === 'portrait';
    const left = portrait || index === 0 ? index : (index % 2 === 1 ? index : index - 1);
    return portrait || left === 0 || left + 1 >= total ? [left + 1] : [left + 1, left + 2];
  }

  function freeZoomImages() {
    zoomUrls.forEach(function (u) { URL.revokeObjectURL(u); });
    zoomUrls = [];
  }

  // Pinta las páginas visibles en alta resolución dentro de la zona de lectura.
  async function renderZoom() {
    const token = ++zoomToken;
    const numbers = currentSpread();
    zoomEl.classList.add('is-busy');
    freeZoomImages();
    zoomPages.replaceChildren();
    const height = scroller.clientHeight || window.innerHeight;
    const width = Math.min(2800, Math.round(height * ratio * ZOOM_MAX * 0.9 * dpr));
    const imgs = numbers.map(function (n) {
      const img = document.createElement('img');
      img.alt = 'Página ' + n + ' ampliada';
      img.className = 'is-loading';
      img.draggable = false;
      img.style.aspectRatio = String(ratio);
      zoomPages.appendChild(img);
      return img;
    });
    for (let i = 0; i < numbers.length; i++) {
      const url = await paint(numbers[i], width, true);
      if (token !== zoomToken) { URL.revokeObjectURL(url); return; }
      zoomUrls.push(url);
      imgs[i].src = url;
      imgs[i].classList.remove('is-loading');
    }
    zoomEl.classList.remove('is-busy');
  }

  function openZoom() {
    if (!zoomEl.hidden) { return; }
    zoomScale = 1.5;
    applyZoom();
    zoomEl.hidden = false;
    root.classList.add('is-zoomed');
    root.classList.remove('is-idle');
    scroller.scrollTo(0, 0);
    renderZoom().then(function () {
      // Empieza centrado: es lo que se espera al ampliar.
      scroller.scrollLeft = (scroller.scrollWidth - scroller.clientWidth) / 2;
      scroller.scrollTop = (scroller.scrollHeight - scroller.clientHeight) / 2;
    });
  }

  function closeZoom() {
    if (zoomEl.hidden) { return; }
    zoomToken++;
    zoomEl.hidden = true;
    root.classList.remove('is-zoomed');
    zoomPages.replaceChildren();
    freeZoomImages();
  }

  function setZoom(next) {
    const cx = (scroller.scrollLeft + scroller.clientWidth / 2) / scroller.scrollWidth;
    const cy = (scroller.scrollTop + scroller.clientHeight / 2) / scroller.scrollHeight;
    zoomScale = Math.max(ZOOM_MIN, Math.min(ZOOM_MAX, next));
    applyZoom();
    // Mantiene el centro de lo que se está viendo.
    scroller.scrollLeft = cx * scroller.scrollWidth - scroller.clientWidth / 2;
    scroller.scrollTop = cy * scroller.scrollHeight - scroller.clientHeight / 2;
  }

  zoomEl.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-zoom]');
    if (!btn) { return; }
    const act = btn.dataset.zoom;
    if (act === 'close') { closeZoom(); }
    if (act === 'in') { setZoom(zoomScale + 0.25); }
    if (act === 'out') { setZoom(zoomScale - 0.25); }
  });

  // Arrastrar para moverse por la página (ratón; en táctil ya desplaza el navegador).
  let drag = null;
  scroller.addEventListener('pointerdown', function (e) {
    if (e.pointerType !== 'mouse' || e.button !== 0) { return; }
    drag = { x: e.clientX, y: e.clientY, left: scroller.scrollLeft, top: scroller.scrollTop };
    scroller.setPointerCapture(e.pointerId);
    scroller.classList.add('is-dragging');
  });
  scroller.addEventListener('pointermove', function (e) {
    if (!drag) { return; }
    scroller.scrollLeft = drag.left - (e.clientX - drag.x);
    scroller.scrollTop = drag.top - (e.clientY - drag.y);
  });
  ['pointerup', 'pointercancel'].forEach(function (ev) {
    scroller.addEventListener(ev, function () { drag = null; scroller.classList.remove('is-dragging'); });
  });
  scroller.addEventListener('dblclick', closeZoom);
  scroller.addEventListener('wheel', function (e) {
    if (!e.ctrlKey) { return; }
    e.preventDefault();
    setZoom(zoomScale + (e.deltaY < 0 ? 0.25 : -0.25));
  }, { passive: false });

  bookEl.addEventListener('dblclick', openZoom);

  root.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-act]');
    if (!btn) { return; }
    const act = btn.dataset.act;
    if (act === 'zoom') { zoomEl.hidden ? openZoom() : closeZoom(); }
    if (act === 'fullscreen') { toggleFullscreen(); }
    if (act === 'share') { share(); }
  });

  /* ---------- Interfaz inmersiva: las barras se esconden al leer (ratón) ---------- */
  const coarse = window.matchMedia('(pointer: coarse)').matches;
  if (!coarse) {
    let idle;
    const wake = function () {
      root.classList.remove('is-idle');
      clearTimeout(idle);
      idle = setTimeout(function () { root.classList.add('is-idle'); }, 3200);
    };
    ['mousemove', 'mousedown', 'keydown', 'touchstart'].forEach(function (ev) {
      document.addEventListener(ev, wake, { passive: true });
    });
    wake();
  }

  window.addEventListener('pagehide', function () {
    urls.forEach(function (u) { URL.revokeObjectURL(u); });
  });
}
