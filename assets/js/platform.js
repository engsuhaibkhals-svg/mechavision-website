/* Mechavision Platform JS — shared utilities for all modules.
   No external dependencies. Living Eye design. */
(function () {
  'use strict';
  var MV = window.MV = window.MV || {};

  /* ---------- helpers ---------- */
  MV.$ = function (sel, root) { return (root || document).querySelector(sel); };
  MV.$$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  MV.esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };
  MV.money = function (n, cur) {
    var v = Number(n || 0);
    var s = v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return cur ? s + ' ' + cur : s;
  };
  MV.num = function (n) { return Number(n || 0).toLocaleString('en-US'); };
  MV.clamp = function (v, lo, hi) { return Math.max(lo, Math.min(hi, v)); };
  MV.debounce = function (fn, ms) {
    var t = null;
    return function () {
      var args = arguments, self = this;
      clearTimeout(t);
      t = setTimeout(function () { fn.apply(self, args); }, ms || 250);
    };
  };
  MV.store = {
    get: function (key, fallback) {
      try {
        var raw = localStorage.getItem('mv:' + key);
        return raw === null ? fallback : JSON.parse(raw);
      } catch (e) { return fallback; }
    },
    set: function (key, value) {
      try { localStorage.setItem('mv:' + key, JSON.stringify(value)); } catch (e) {}
    },
    remove: function (key) {
      try { localStorage.removeItem('mv:' + key); } catch (e) {}
    }
  };

  /* ---------- toasts ---------- */
  MV.toast = function (msg, ms) {
    var zone = MV.$('.mv-toast-zone');
    if (!zone) {
      zone = document.createElement('div');
      zone.className = 'mv-toast-zone';
      document.body.appendChild(zone);
    }
    var el = document.createElement('div');
    el.className = 'mv-toast';
    el.textContent = msg;
    zone.appendChild(el);
    setTimeout(function () {
      el.style.opacity = '0';
      el.style.transition = 'opacity .35s';
      setTimeout(function () { el.remove(); }, 380);
    }, ms || 3400);
  };

  /* ---------- modal ---------- */
  MV.modal = function (title, bodyHtml) {
    var back = document.createElement('div');
    back.className = 'mv-modal-back open';
    back.innerHTML = '<div class="mv-modal" role="dialog" aria-modal="true">' +
      '<div class="mv-between"><h3>' + MV.esc(title) + '</h3>' +
      '<button type="button" class="mv-btn mv-btn-ghost mv-btn-sm" data-close>✕</button></div>' +
      '<div class="mv-modal-body">' + bodyHtml + '</div></div>';
    document.body.appendChild(back);
    function close() { back.remove(); document.removeEventListener('keydown', onKey); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    back.addEventListener('click', function (e) {
      if (e.target === back || e.target.hasAttribute('data-close')) close();
    });
    document.addEventListener('keydown', onKey);
    return { el: back, close: close };
  };
  MV.confirm = function (msg, onYes) {
    var m = MV.modal('Mechavision',
      '<p style="margin-bottom:18px">' + MV.esc(msg) + '</p>' +
      '<div class="mv-flex-wrap"><button type="button" class="mv-btn mv-btn-red" data-yes>✓</button>' +
      '<button type="button" class="mv-btn mv-btn-ghost" data-no>✕</button></div>');
    MV.$('[data-yes]', m.el).addEventListener('click', function () { m.close(); if (onYes) onYes(); });
    MV.$('[data-no]', m.el).addEventListener('click', function () { m.close(); });
  };

  /* ---------- tabs ---------- */
  MV.initTabs = function (root) {
    MV.$$('[data-mv-tabs]', root).forEach(function (wrap) {
      var tabs = MV.$$('[data-tab]', wrap);
      var panels = MV.$$('[data-panel]', wrap);
      function show(name) {
        tabs.forEach(function (t) { t.classList.toggle('on', t.getAttribute('data-tab') === name); });
        panels.forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== name; });
        MV.store.set('tab:' + (wrap.id || 'x'), name);
      }
      tabs.forEach(function (t) {
        t.addEventListener('click', function () { show(t.getAttribute('data-tab')); });
      });
      var saved = MV.store.get('tab:' + (wrap.id || 'x'), null);
      if (saved && tabs.some(function (t) { return t.getAttribute('data-tab') === saved; })) show(saved);
      else if (tabs.length) show(tabs[0].getAttribute('data-tab'));
    });
  };

  /* ---------- datatable: search + sort + paginate ---------- */
  MV.dataTable = function (table, opts) {
    if (!table) return;
    opts = opts || {};
    var perPage = opts.perPage || 10;
    var tbody = table.tBodies[0];
    if (!tbody) return;
    var allRows = Array.prototype.slice.call(tbody.rows);
    var page = 1, query = '', sortCol = -1, sortDir = 1;
    var pager = document.createElement('div');
    pager.className = 'mv-pagination';
    table.parentNode.insertBefore(pager, table.nextSibling);
    function visibleRows() {
      var rows = allRows.filter(function (r) {
        return !query || r.textContent.toLowerCase().indexOf(query) !== -1;
      });
      if (sortCol >= 0) {
        rows.sort(function (a, b) {
          var av = a.cells[sortCol] ? a.cells[sortCol].textContent.trim() : '';
          var bv = b.cells[sortCol] ? b.cells[sortCol].textContent.trim() : '';
          var an = parseFloat(av.replace(/[^0-9.\-]/g, '')), bn = parseFloat(bv.replace(/[^0-9.\-]/g, ''));
          if (!isNaN(an) && !isNaN(bn) && av.match(/[0-9]/) && bv.match(/[0-9]/)) return (an - bn) * sortDir;
          return av.localeCompare(bv) * sortDir;
        });
      }
      return rows;
    }
    function render() {
      var rows = visibleRows();
      var pages = Math.max(1, Math.ceil(rows.length / perPage));
      page = MV.clamp(page, 1, pages);
      var start = (page - 1) * perPage;
      allRows.forEach(function (r) { r.style.display = 'none'; });
      rows.slice(start, start + perPage).forEach(function (r) {
        r.style.display = '';
        tbody.appendChild(r);
      });
      pager.innerHTML = '';
      if (pages <= 1) return;
      for (var i = 1; i <= pages; i++) {
        (function (n) {
          var b = document.createElement(n === page ? 'span' : 'a');
          b.textContent = n;
          if (n === page) b.className = 'on';
          else { b.href = '#'; b.addEventListener('click', function (e) { e.preventDefault(); page = n; render(); }); }
          pager.appendChild(b);
        })(i);
      }
    }
    MV.$$('th', table).forEach(function (th, idx) {
      th.style.cursor = 'pointer';
      th.title = 'Sort';
      th.addEventListener('click', function () {
        if (sortCol === idx) sortDir *= -1; else { sortCol = idx; sortDir = 1; }
        render();
      });
    });
    if (opts.searchInput) {
      opts.searchInput.addEventListener('input', MV.debounce(function (e) {
        query = e.target.value.trim().toLowerCase(); page = 1; render();
      }, 180));
    }
    render();
    return { refresh: render };
  };

  /* ---------- canvas charts ---------- */
  function setupCanvas(canvas, h) {
    var dpr = window.devicePixelRatio || 1;
    var w = canvas.clientWidth || canvas.parentNode.clientWidth || 600;
    canvas.width = w * dpr;
    canvas.height = (h || 260) * dpr;
    canvas.style.height = (h || 260) + 'px';
    var ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);
    return { ctx: ctx, w: w, h: h || 260 };
  }
  MV.barChart = function (canvas, labels, values, opts) {
    if (!canvas) return;
    opts = opts || {};
    var s = setupCanvas(canvas, opts.height);
    var ctx = s.ctx, pad = 38, max = Math.max.apply(null, values.concat([1])) * 1.15;
    var bw = (s.w - pad * 2) / Math.max(1, values.length);
    ctx.clearRect(0, 0, s.w, s.h);
    ctx.strokeStyle = '#232328'; ctx.fillStyle = '#9a9da8'; ctx.font = '11px sans-serif';
    for (var g = 0; g <= 4; g++) {
      var y = s.h - pad - (s.h - pad * 2) * g / 4;
      ctx.beginPath(); ctx.moveTo(pad, y); ctx.lineTo(s.w - pad, y); ctx.stroke();
      ctx.fillText(MV.num(Math.round(max * g / 4)), 2, y + 4);
    }
    values.forEach(function (v, i) {
      var bh = (s.h - pad * 2) * v / max;
      var x = pad + i * bw + bw * 0.18, y = s.h - pad - bh;
      var grad = ctx.createLinearGradient(0, y, 0, s.h - pad);
      grad.addColorStop(0, opts.color || '#ff2b47');
      grad.addColorStop(1, opts.color2 || '#9d0a20');
      ctx.fillStyle = grad;
      ctx.beginPath();
      if (ctx.roundRect) ctx.roundRect(x, y, bw * 0.64, bh, 6); else ctx.rect(x, y, bw * 0.64, bh);
      ctx.fill();
      ctx.fillStyle = '#f2f2f4';
      ctx.textAlign = 'center';
      ctx.fillText(MV.num(v), x + bw * 0.32, y - 6);
      ctx.fillStyle = '#9a9da8';
      ctx.fillText(String(labels[i] || ''), x + bw * 0.32, s.h - pad + 18);
      ctx.textAlign = 'left';
    });
  };
  MV.lineChart = function (canvas, labels, series, opts) {
    if (!canvas) return;
    opts = opts || {};
    var s = setupCanvas(canvas, opts.height);
    var ctx = s.ctx, pad = 38;
    var all = [];
    series.forEach(function (sr) { all = all.concat(sr.values); });
    var max = Math.max.apply(null, all.concat([1])) * 1.15;
    var min = Math.min.apply(null, all.concat([0]));
    if (min > 0) min = 0;
    function X(i, n) { return pad + (s.w - pad * 2) * (n <= 1 ? 0.5 : i / (n - 1)); }
    function Y(v) { return s.h - pad - (s.h - pad * 2) * (v - min) / (max - min || 1); }
    ctx.clearRect(0, 0, s.w, s.h);
    ctx.strokeStyle = '#232328'; ctx.fillStyle = '#9a9da8'; ctx.font = '11px sans-serif';
    for (var g = 0; g <= 4; g++) {
      var y = s.h - pad - (s.h - pad * 2) * g / 4;
      ctx.beginPath(); ctx.moveTo(pad, y); ctx.lineTo(s.w - pad, y); ctx.stroke();
      ctx.fillText(MV.num(Math.round(min + (max - min) * g / 4)), 2, y + 4);
    }
    labels.forEach(function (lb, i) {
      if (labels.length > 14 && i % Math.ceil(labels.length / 14) !== 0) return;
      ctx.fillStyle = '#9a9da8'; ctx.textAlign = 'center';
      ctx.fillText(String(lb), X(i, labels.length), s.h - pad + 18);
      ctx.textAlign = 'left';
    });
    series.forEach(function (sr) {
      ctx.strokeStyle = sr.color || '#ff2b47';
      ctx.lineWidth = 2.5;
      ctx.beginPath();
      sr.values.forEach(function (v, i) {
        var x = X(i, sr.values.length), y = Y(v);
        if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
      });
      ctx.stroke();
      if (sr.fill) {
        ctx.lineTo(X(sr.values.length - 1, sr.values.length), s.h - pad);
        ctx.lineTo(X(0, sr.values.length), s.h - pad);
        ctx.closePath();
        ctx.fillStyle = sr.fill;
        ctx.fill();
      }
      ctx.fillStyle = sr.color || '#ff2b47';
      sr.values.forEach(function (v, i) {
        ctx.beginPath();
        ctx.arc(X(i, sr.values.length), Y(v), 3.5, 0, Math.PI * 2);
        ctx.fill();
      });
    });
  };
  MV.donutChart = function (canvas, labels, values, colors) {
    if (!canvas) return;
    var s = setupCanvas(canvas, 260);
    var ctx = s.ctx;
    var cx = s.w / 2, cy = s.h / 2, r = Math.min(cx, cy) - 24;
    var total = values.reduce(function (a, b) { return a + b; }, 0) || 1;
    var palette = colors || ['#e8102e', '#c9a227', '#3aa0ff', '#2ecc71', '#9b59ff', '#f5a623', '#1abc9c', '#c9ccd4'];
    var start = -Math.PI / 2;
    ctx.clearRect(0, 0, s.w, s.h);
    values.forEach(function (v, i) {
      var sweep = Math.PI * 2 * v / total;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.arc(cx, cy, r, start, start + sweep);
      ctx.closePath();
      ctx.fillStyle = palette[i % palette.length];
      ctx.fill();
      start += sweep;
    });
    ctx.beginPath();
    ctx.arc(cx, cy, r * 0.58, 0, Math.PI * 2);
    ctx.fillStyle = '#101013';
    ctx.fill();
    ctx.fillStyle = '#f2f2f4';
    ctx.font = 'bold 20px sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(MV.num(total), cx, cy + 7);
    ctx.textAlign = 'left';
    return palette;
  };

  /* ---------- kanban drag & drop ---------- */
  MV.initKanban = function (root, onDrop) {
    var dragged = null;
    MV.$$('.mv-kanban-card', root).forEach(function (card) {
      card.setAttribute('draggable', 'true');
      card.addEventListener('dragstart', function () {
        dragged = card;
        card.classList.add('dragging');
      });
      card.addEventListener('dragend', function () {
        card.classList.remove('dragging');
        MV.$$('.mv-kanban-col', root).forEach(function (c) { c.classList.remove('drop'); });
      });
    });
    MV.$$('.mv-kanban-col', root).forEach(function (col) {
      col.addEventListener('dragover', function (e) { e.preventDefault(); col.classList.add('drop'); });
      col.addEventListener('dragleave', function () { col.classList.remove('drop'); });
      col.addEventListener('drop', function (e) {
        e.preventDefault();
        col.classList.remove('drop');
        if (!dragged) return;
        col.appendChild(dragged);
        if (onDrop) onDrop(dragged.getAttribute('data-id'), col.getAttribute('data-stage'));
      });
    });
  };

  /* ---------- calendar renderer ---------- */
  MV.calendar = function (el, year, month, events) {
    if (!el) return;
    events = events || {};
    var first = new Date(year, month, 1);
    var days = new Date(year, month + 1, 0).getDate();
    var startDow = (first.getDay() + 6) % 7; // Monday first
    var today = new Date();
    var dows = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    var html = dows.map(function (d) { return '<div class="dow">' + d + '</div>'; }).join('');
    for (var i = 0; i < startDow; i++) html += '<div></div>';
    for (var d = 1; d <= days; d++) {
      var key = year + '-' + String(month + 1).padStart(2, '0') + '-' + String(d).padStart(2, '0');
      var isToday = today.getFullYear() === year && today.getMonth() === month && today.getDate() === d;
      html += '<div class="day' + (isToday ? ' today' : '') + '"><b>' + d + '</b>';
      (events[key] || []).forEach(function (ev) {
        html += '<span class="ev" title="' + MV.esc(ev) + '">' + MV.esc(ev) + '</span>';
      });
      html += '</div>';
    }
    el.innerHTML = html;
    el.classList.add('mv-calendar');
  };

  /* ---------- counters / reveal ---------- */
  MV.animateCounters = function (root) {
    MV.$$('[data-count]', root).forEach(function (el) {
      var target = parseFloat(el.getAttribute('data-count')) || 0;
      var dur = 1100, t0 = null;
      function step(ts) {
        if (!t0) t0 = ts;
        var p = MV.clamp((ts - t0) / dur, 0, 1);
        el.textContent = MV.num(Math.round(target * (1 - Math.pow(1 - p, 3))));
        if (p < 1) requestAnimationFrame(step);
      }
      requestAnimationFrame(step);
    });
  };

  /* ---------- copy helper ---------- */
  MV.copy = function (text, okMsg) {
    function done() { MV.toast(okMsg || 'Copied ✓'); }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { fallback(); });
    } else fallback();
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      ta.remove();
    }
  };

  /* ---------- drawer ---------- */
  MV.drawer = function (el, open) {
    if (!el) return;
    el.classList.toggle('open', open !== false);
  };

  /* ---------- form guard: confirm + double-submit ---------- */
  MV.initFormGuards = function (root) {
    MV.$$('form[data-confirm]', root).forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (!form.dataset.confirmed) {
          e.preventDefault();
          MV.confirm(form.getAttribute('data-confirm'), function () {
            form.dataset.confirmed = '1';
            form.submit();
          });
        }
      });
    });
    MV.$$('form', root).forEach(function (form) {
      form.addEventListener('submit', function () {
        MV.$$('button[type="submit"],input[type="submit"]', form).forEach(function (b) {
          setTimeout(function () { b.disabled = true; }, 0);
          setTimeout(function () { b.disabled = false; }, 4000);
        });
      });
    });
  };

  /* ---------- star rating input ---------- */
  MV.starInput = function (wrap, hiddenInput) {
    if (!wrap) return;
    var value = parseInt(hiddenInput && hiddenInput.value, 10) || 0;
    function paint() {
      MV.$$('button', wrap).forEach(function (b, i) {
        b.textContent = i < value ? '★' : '☆';
        b.style.color = i < value ? '#c9a227' : '#9a9da8';
      });
    }
    wrap.innerHTML = '';
    for (var i = 1; i <= 5; i++) {
      (function (n) {
        var b = document.createElement('button');
        b.type = 'button';
        b.style.cssText = 'background:none;border:none;font-size:1.7rem;cursor:pointer;padding:2px';
        b.addEventListener('click', function () {
          value = n;
          if (hiddenInput) hiddenInput.value = n;
          paint();
        });
        wrap.appendChild(b);
      })(i);
    }
    paint();
  };

  /* ---------- file drop zone ---------- */
  MV.dropZone = function (el, input) {
    if (!el || !input) return;
    el.addEventListener('click', function () { input.click(); });
    ['dragenter', 'dragover'].forEach(function (ev) {
      el.addEventListener(ev, function (e) { e.preventDefault(); el.classList.add('over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      el.addEventListener(ev, function (e) { e.preventDefault(); el.classList.remove('over'); });
    });
    el.addEventListener('drop', function (e) {
      if (e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        el.querySelector('[data-file-name]') &&
          (el.querySelector('[data-file-name]').textContent = e.dataTransfer.files[0].name);
      }
    });
    input.addEventListener('change', function () {
      var label = el.querySelector('[data-file-name]');
      if (label && input.files.length) label.textContent = input.files[0].name;
    });
  };

  document.addEventListener('DOMContentLoaded', function () {
    MV.initTabs(document);
    MV.initFormGuards(document);
    MV.animateCounters(document);
  });
})();
