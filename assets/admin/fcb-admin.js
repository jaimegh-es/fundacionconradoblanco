/**
 * Panel de Biblioteca: herramientas de mantenimiento, importación y actividades.
 * JS vanilla; todo lo que necesita llega en la variable global fcbAdmin.
 */
(function () {
  'use strict';

  var cfg = window.fcbAdmin;
  if (!cfg) {
    return;
  }
  var t = cfg.i18n;

  /* ---------- Utilidades ---------- */

  function post(action, data, extra) {
    var body = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) {
      Object.keys(data || {}).forEach(function (key) {
        var value = data[key];
        if (Array.isArray(value)) {
          value.forEach(function (v) { body.append(key + '[]', v); });
        } else {
          body.append(key, value);
        }
      });
    }
    body.append('action', action);
    body.append('nonce', cfg.nonce);

    return fetch(cfg.ajax, Object.assign({ method: 'POST', credentials: 'same-origin', body: body }, extra || {}))
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (!json.success) {
          var err = new Error((json.data && json.data.message) || t.networkError);
          err.data = json.data;
          throw err;
        }
        return json.data;
      });
  }

  function qs(root, sel) { return root.querySelector(sel); }

  function setStatus(tool, type, text) {
    var el = qs(tool, '.fcb-status');
    if (!el) { return; }
    el.className = 'fcb-status' + (type ? ' is-' + type : '');
    el.textContent = text || '';
  }

  function setBusy(btn, busy) {
    if (!btn) { return; }
    btn.disabled = !!busy;
    btn.classList.toggle('is-busy', !!busy);
  }

  function showLog(tool, items, opts) {
    var ul = qs(tool, '.fcb-log');
    if (!ul) { return; }
    ul.innerHTML = '';
    ul.hidden = !items.length;
    items.forEach(function (item) {
      var li = document.createElement('li');
      if (item.type) { li.className = 'is-' + item.type; }
      if (opts && opts.checks) {
        var label = document.createElement('label');
        var cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = true;
        cb.value = item.id;
        label.appendChild(cb);
        var span = document.createElement('span');
        span.innerHTML = item.html;
        label.appendChild(span);
        li.appendChild(label);
      } else {
        li.innerHTML = item.html;
      }
      ul.appendChild(li);
    });
  }

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function setProgress(tool, pct) {
    var wrap = qs(tool, '.fcb-progress');
    if (!wrap) { return; }
    wrap.hidden = pct == null;
    if (pct != null) {
      qs(wrap, '.fcb-progress__bar').style.width = Math.round(pct) + '%';
    }
  }

  function on(tool, sel, fn) {
    var el = qs(tool, sel);
    if (el) { el.addEventListener('click', function (e) { e.preventDefault(); fn(el); }); }
  }

  function fail(tool, err) {
    setStatus(tool, 'error', err && err.message ? err.message : t.networkError);
  }

  /* ---------- Portadas (en el navegador con pdf.js, respaldo en servidor) ---------- */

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

  function renderFirstPage(url) {
    return loadPdfjs().then(function (pdfjs) {
      return pdfjs.getDocument({ url: url, isEvalSupported: false, enableXfa: false }).promise;
    }).then(function (pdf) {
      return pdf.getPage(1).then(function (page) {
        var base = page.getViewport({ scale: 1 });
        var scale = Math.min(2.5, 900 / base.width);
        var vp = page.getViewport({ scale: scale });
        var canvas = document.createElement('canvas');
        canvas.width = Math.floor(vp.width);
        canvas.height = Math.floor(vp.height);
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        return page.render({ canvasContext: ctx, viewport: vp }).promise.then(function () {
          pdf.destroy();
          return new Promise(function (resolve, reject) {
            canvas.toBlob(function (blob) {
              blob ? resolve(blob) : reject(new Error('canvas'));
            }, 'image/jpeg', 0.86);
          });
        });
      });
    });
  }

  function initCovers(tool) {
    on(tool, '[data-fcb-run]', function (btn) {
      setBusy(btn, true);
      setStatus(tool, 'info', t.working);
      showLog(tool, []);

      post('fcb_cover_queue', {}).then(function (data) {
        var queue = data.queue;
        if (!queue.length) {
          setStatus(tool, 'ok', t.noCovers);
          setBusy(btn, false);
          return;
        }

        var done = 0, ok = 0, log = [];
        setProgress(tool, 0);

        function next() {
          if (done >= queue.length) {
            setProgress(tool, null);
            setBusy(btn, false);
            setStatus(tool, ok === queue.length ? 'ok' : 'warn', t.coverDone + ': ' + ok + ' / ' + queue.length);
            return;
          }
          var book = queue[done];
          setStatus(tool, 'info', (done + 1) + ' / ' + queue.length + ' — ' + book.title);

          renderFirstPage(book.pdf).then(function (blob) {
            var fd = new FormData();
            fd.append('book_id', book.id);
            fd.append('cover', blob, 'portada.jpg');
            return post('fcb_cover_upload', fd);
          }).catch(function () {
            // El navegador no pudo (PDF en otro dominio, etc.): respaldo en el servidor.
            return post('fcb_cover_server', { book_id: book.id });
          }).then(function () {
            ok++;
            log.push({ type: 'ok', html: '✔ ' + esc(book.title) });
          }).catch(function (err) {
            log.push({ type: 'error', html: '✖ ' + esc(book.title) + ' — ' + esc(err.message) });
          }).then(function () {
            done++;
            setProgress(tool, (done / queue.length) * 100);
            showLog(tool, log);
            next();
          });
        }
        next();
      }).catch(function (err) {
        fail(tool, err);
        setBusy(btn, false);
      });
    });
  }

  /* ---------- Colecciones ---------- */

  function initCollections(tool) {
    var apply = qs(tool, '[data-fcb-apply]');
    on(tool, '[data-fcb-run]', function (btn) {
      setBusy(btn, true);
      apply.hidden = true;
      setStatus(tool, 'info', t.working);
      post('fcb_collections_plan', {}).then(function (data) {
        setBusy(btn, false);
        if (!data.items.length) {
          setStatus(tool, 'ok', t.noPlan);
          showLog(tool, []);
          return;
        }
        setStatus(tool, 'warn', data.items.length + ' →');
        showLog(tool, data.items.map(function (i) {
          return { html: esc(i.title) + ' <span class="fcb-arrow">→</span> <strong>' + esc(i.name) + '</strong>' };
        }));
        apply.hidden = false;
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
    on(tool, '[data-fcb-apply]', function (btn) {
      setBusy(btn, true);
      post('fcb_collections_apply', {}).then(function (data) {
        setStatus(tool, 'ok', data.message);
        showLog(tool, []);
        btn.hidden = true;
        setBusy(btn, false);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
  }

  /* ---------- Catálogo oficial ---------- */

  function initCatalog(tool) {
    var apply = qs(tool, '[data-fcb-apply]');
    on(tool, '[data-fcb-run]', function (btn) {
      setBusy(btn, true);
      apply.hidden = true;
      setStatus(tool, 'info', t.working);
      post('fcb_catalog_run', {}).then(function (data) {
        setBusy(btn, false);
        setStatus(tool, data.pending ? 'warn' : 'ok', data.message);
        apply.hidden = !data.pending;
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
    on(tool, '[data-fcb-apply]', function (btn) {
      if (!window.confirm(t.confirmCatalog)) { return; }
      setBusy(btn, true);
      post('fcb_catalog_run', { apply: 1 }).then(function (data) {
        setStatus(tool, 'ok', data.message);
        btn.hidden = true;
        setBusy(btn, false);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
  }

  /* ---------- Duplicados ---------- */

  function initDupes(tool) {
    var apply = qs(tool, '[data-fcb-apply]');
    on(tool, '[data-fcb-run]', function (btn) {
      setBusy(btn, true);
      apply.hidden = true;
      setStatus(tool, 'info', t.working);
      post('fcb_dupes_scan', {}).then(function (data) {
        setBusy(btn, false);
        if (!data.items.length) {
          setStatus(tool, 'ok', t.noDupes);
          showLog(tool, []);
          return;
        }
        setStatus(tool, 'warn', data.items.length + ' ✕');
        showLog(tool, data.items.map(function (i) {
          return {
            id: i.id,
            html: '<strong>' + esc(i.title) + '</strong> <small>(' + esc(i.reason) + ')</small><br><small>' + esc(t.keepLabel) + ' ' + esc(i.keep_title) + '</small>'
          };
        }), { checks: true });
        apply.hidden = false;
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
    on(tool, '[data-fcb-apply]', function (btn) {
      var ids = Array.prototype.map.call(tool.querySelectorAll('.fcb-log input:checked'), function (cb) { return cb.value; });
      if (!ids.length || !window.confirm(t.confirmTrash)) { return; }
      setBusy(btn, true);
      post('fcb_dupes_trash', { ids: ids }).then(function (data) {
        setStatus(tool, 'ok', data.message);
        showLog(tool, []);
        btn.hidden = true;
        setBusy(btn, false);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
  }

  /* ---------- Importaciones ---------- */

  function initImport(tool) {
    on(tool, '[data-fcb-run]', function (btn) {
      var json = qs(tool, 'textarea').value.trim();
      if (!json) { setStatus(tool, 'error', 'JSON'); return; }
      if (!window.confirm(t.confirmImport)) { return; }
      setBusy(btn, true);
      setStatus(tool, 'info', t.working);
      post('fcb_import_books_json', { json: json }).then(function (data) {
        setStatus(tool, data.warnings.length ? 'warn' : 'ok', data.message);
        showLog(tool, data.warnings.map(function (w) { return { type: 'warn', html: esc(w) }; }));
        setBusy(btn, false);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
  }

  function initLegacy(tool) {
    on(tool, '[data-fcb-run]', function (btn) {
      if (!window.confirm(t.confirmLegacy)) { return; }
      setBusy(btn, true);
      setStatus(tool, 'info', t.working);
      post('fcb_legacy_sync', {}).then(function (data) {
        setStatus(tool, data.warnings.length ? 'warn' : 'ok', data.message);
        showLog(tool, data.warnings.map(function (w) { return { type: 'warn', html: esc(w) }; }));
        setBusy(btn, false);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
  }

  /* ---------- Actividades ---------- */

  function initActividad(tool) {
    var steps = tool.querySelectorAll('.fcb-step');
    var stepper = tool.querySelectorAll('.fcb-stepper li');
    var text = qs(tool, '#fcb-act-text');

    function go(show, current) {
      current = current || show;
      steps.forEach(function (s) { s.hidden = Number(s.dataset.step) > show; });
      stepper.forEach(function (li, i) {
        li.classList.toggle('is-current', i === current - 1);
        li.classList.toggle('is-done', i < current - 1);
      });
    }

    on(tool, '[data-fcb-extract]', function (btn) {
      var file = qs(tool, '#fcb-act-file').files[0];
      if (!file) { setStatus(tool, 'error', t.pickPdf); return; }
      var fd = new FormData();
      fd.append('pdf_file', file);
      setBusy(btn, true);
      setStatus(tool, 'info', t.working);
      post('fcb_pdf_text', fd).then(function (data) {
        text.value = data.text;
        setStatus(tool, 'ok', '');
        go(3, 2);
        setBusy(btn, false);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });

    on(tool, '[data-fcb-clean]', function () {
      var out = text.value;
      qs(tool, '#fcb-act-regex').value.split('\n').forEach(function (rule) {
        rule = rule.trim();
        if (!rule) { return; }
        try {
          var m = rule.match(/^\/(.+)\/([a-z]*)$/);
          out = out.replace(m ? new RegExp(m[1], m[2]) : new RegExp(rule, 'gi'), '');
        } catch (e) { /* regla inválida: se ignora */ }
      });
      text.value = out.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
      setStatus(tool, 'ok', t.applyRegexDone);
      go(3, 3);
    });

    on(tool, '[data-fcb-create]', function (btn) {
      var title = qs(tool, '#fcb-act-title').value.trim();
      if (!title) { setStatus(tool, 'error', t.needTitle); return; }
      if (!text.value.trim()) { setStatus(tool, 'error', t.needText); return; }
      setBusy(btn, true);
      setStatus(tool, 'info', t.working);
      post('fcb_create_actividad', {
        title: title,
        content: text.value,
        parent: qs(tool, '#fcb-act-parent').value,
        add_to_menu: qs(tool, '#fcb-act-menu').checked ? 1 : ''
      }).then(function (data) {
        var el = qs(tool, '.fcb-status');
        el.className = 'fcb-status is-ok';
        el.innerHTML = esc(data.message) + ' <a href="' + esc(data.edit_url) + '">' + esc(t.openEditor) + '</a>' +
          (data.view_url ? ' · <a href="' + esc(data.view_url) + '" target="_blank" rel="noopener">' + esc(t.preview) + '</a>' : '') +
          (data.menu_note ? '<br><small>' + esc(data.menu_note) + '</small>' : '');
        setBusy(btn, false);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });

    go(1);
  }

  /* ---------- Sistema ---------- */

  function initUpdate(tool) {
    on(tool, '[data-fcb-run]', function (btn) {
      if (!window.confirm(t.confirmUpdate)) { return; }
      setBusy(btn, true);
      setStatus(tool, 'info', t.working);
      post('fcb_update_theme', {}).then(function (data) {
        setStatus(tool, 'ok', data.message);
        setTimeout(function () { window.location.reload(); }, 1500);
      }).catch(function (err) { fail(tool, err); setBusy(btn, false); });
    });
  }

  var tools = {
    covers: initCovers,
    collections: initCollections,
    catalog: initCatalog,
    dupes: initDupes,
    import: initImport,
    legacy: initLegacy,
    actividad: initActividad,
    update: initUpdate
  };

  document.querySelectorAll('[data-fcb-tool]').forEach(function (el) {
    var init = tools[el.dataset.fcbTool];
    if (init) { init(el); }
  });
})();
