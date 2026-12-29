/**
 * Actividades: crea una página editable a partir del PDF de una memoria anual.
 * El texto se saca en el navegador con pdf.js y se limpia solo: se descartan las
 * cabeceras y pies repetidos en las páginas y los números de página
 * («Página 1 de 8»), y las líneas se juntan en párrafos.
 */
(function () {
  'use strict';

  var cfg = window.fcbAdmin;
  var tool = document.querySelector('[data-fcb-tool="actividad"]');
  if (!cfg || !tool) {
    return;
  }
  var t = cfg.i18n;

  var fileInput = tool.querySelector('#fcb-act-file');
  var text = tool.querySelector('#fcb-act-text');
  var status = tool.querySelector('.fcb-status');
  var bar = tool.querySelector('.fcb-progress');
  var steps = tool.querySelectorAll('.fcb-step');

  function setStatus(type, msg) {
    status.className = 'fcb-status' + (type ? ' is-' + type : '');
    status.textContent = msg || '';
  }

  function showSteps(upTo) {
    steps.forEach(function (s) { s.hidden = Number(s.dataset.step) > upTo; });
  }

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  /* ---------- Extracción y limpieza ---------- */

  var BAND = 0.12; // franja superior e inferior donde viven cabeceras y pies.

  function norm(s) {
    return s.toLowerCase().replace(/\d+/g, '#').replace(/\s+/g, ' ').trim();
  }

  function isPageNumber(s) {
    return /^\s*(p[áa]g(ina)?\.?\s*)?\d{1,4}(\s*(de|\/)\s*\d{1,4})?\s*$/i.test(s) ||
      /^\s*p[áa]gina\s+\d+\s*(de|\/)\s*\d+\s*$/i.test(s);
  }

  /** Líneas de una página: [{text, y (0 = arriba, 1 = abajo), size}] */
  function pageLines(content, height) {
    var items = content.items.filter(function (i) { return i.str && i.str.trim() !== '' || i.hasEOL; });
    var rows = [];
    items.forEach(function (it) {
      var y = it.transform[5];
      var row = rows.find(function (r) { return Math.abs(r.y - y) < 2.5; });
      if (!row) { row = { y: y, parts: [], size: 0 }; rows.push(row); }
      row.parts.push({ x: it.transform[4], s: it.str });
      row.size = Math.max(row.size, it.height || Math.abs(it.transform[3]) || 10);
    });
    rows.sort(function (a, b) { return b.y - a.y; });
    return rows.map(function (r) {
      r.parts.sort(function (a, b) { return a.x - b.x; });
      return {
        text: r.parts.map(function (p) { return p.s; }).join(' ').replace(/\s+/g, ' ').trim(),
        y: 1 - r.y / height,
        size: r.size
      };
    }).filter(function (l) { return l.text; });
  }

  function buildText(pages) {
    // Líneas de cabecera o pie: repetidas (salvo los números) en muchas páginas.
    var seen = {};
    pages.forEach(function (lines) {
      var uniq = {};
      lines.forEach(function (l) {
        if (l.y < BAND || l.y > 1 - BAND) { uniq[norm(l.text)] = true; }
      });
      Object.keys(uniq).forEach(function (k) { seen[k] = (seen[k] || 0) + 1; });
    });
    var minRepeat = Math.max(3, Math.ceil(pages.length * 0.25));

    var paragraphs = [];
    pages.forEach(function (lines) {
      var kept = lines.filter(function (l) {
        var inBand = l.y < BAND || l.y > 1 - BAND;
        if (isPageNumber(l.text) && (inBand || /p[áa]g/i.test(l.text) || /\d\s*(de|\/)\s*\d/.test(l.text))) { return false; }
        return !(inBand && seen[norm(l.text)] >= minRepeat);
      });

      var current = null;
      var prev = null;
      kept.forEach(function (l, idx) {
        var gap = prev ? (l.y - prev.y) : 0; // en fracción de página
        var lineH = (prev ? Math.max(prev.size, l.size) : l.size) || 10;
        var newPara = !current || (prev && (gap * 800 > lineH * 1.9));
        if (newPara) {
          if (current) { paragraphs.push(current); }
          current = { text: l.text, first: idx === 0 };
        } else if (/-$/.test(current.text)) {
          current.text = current.text.slice(0, -1) + l.text;
        } else {
          current.text += ' ' + l.text;
        }
        prev = l;
      });
      if (current) { paragraphs.push(current); }
    });

    // Un párrafo cortado por el salto de página se vuelve a unir.
    var out = [];
    paragraphs.forEach(function (p) {
      var last = out[out.length - 1];
      if (p.first && last && !/[.!?:»"”)]$/.test(last) && /^[a-záéíóúñ]/.test(p.text)) {
        out[out.length - 1] = last + ' ' + p.text;
      } else {
        out.push(p.text);
      }
    });
    return out.join('\n\n');
  }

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

  async function extract(file) {
    var pdfjs = await loadPdfjs();
    var pdf = await pdfjs.getDocument({ data: await file.arrayBuffer(), isEvalSupported: false, enableXfa: false }).promise;
    var pages = [];
    bar.hidden = false;
    for (var n = 1; n <= pdf.numPages; n++) {
      var page = await pdf.getPage(n);
      var vp = page.getViewport({ scale: 1 });
      pages.push(pageLines(await page.getTextContent(), vp.height));
      page.cleanup();
      bar.firstElementChild.style.width = Math.round((n / pdf.numPages) * 100) + '%';
    }
    bar.hidden = true;
    pdf.destroy();
    return buildText(pages);
  }

  fileInput.addEventListener('change', function () {
    var file = fileInput.files[0];
    if (!file) { return; }
    setStatus('info', t.reading);
    showSteps(1);
    extract(file).then(function (result) {
      if (!result.trim()) {
        setStatus('error', t.noText);
        return;
      }
      text.value = result;
      setStatus('', '');
      showSteps(3);
      var title = tool.querySelector('#fcb-act-title');
      if (!title.value) {
        var year = file.name.match(/(?:19|20)\d\d/);
        if (year) { title.value = year[0]; }
      }
    }).catch(function (err) {
      console.error(err);
      bar.hidden = true;
      setStatus('error', t.networkError);
    });
  });

  /* ---------- Crear la página ---------- */

  tool.querySelector('[data-fcb-create]').addEventListener('click', function (e) {
    var btn = e.currentTarget;
    var title = tool.querySelector('#fcb-act-title').value.trim();
    if (!title) { setStatus('error', t.needTitle); return; }
    if (!text.value.trim()) { setStatus('error', t.needText); return; }

    var body = new FormData();
    body.append('action', 'fcb_create_actividad');
    body.append('nonce', cfg.nonce);
    body.append('title', title);
    body.append('content', text.value);
    body.append('parent', tool.querySelector('#fcb-act-parent').value);
    if (tool.querySelector('#fcb-act-menu').checked) { body.append('add_to_menu', '1'); }

    btn.disabled = true;
    setStatus('info', t.working);
    fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        btn.disabled = false;
        if (!json.success) { throw new Error((json.data && json.data.message) || t.networkError); }
        var d = json.data;
        status.className = 'fcb-status is-ok';
        status.innerHTML = esc(d.message) + ' <a href="' + esc(d.edit_url) + '">' + esc(t.openEditor) + '</a>' +
          (d.view_url ? ' · <a href="' + esc(d.view_url) + '" target="_blank" rel="noopener">' + esc(t.preview) + '</a>' : '') +
          (d.menu_note ? '<br><small>' + esc(d.menu_note) + '</small>' : '');
      })
      .catch(function (err) {
        btn.disabled = false;
        setStatus('error', err.message || t.networkError);
      });
  });

  showSteps(1);
})();
