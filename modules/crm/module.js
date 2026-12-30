/* Mechavision CRM — kanban drag, filters, quote builder, funnel chart, toasts.
   Everything degrades: stage <select> forms work without JS, drag is a bonus. */
(function () {
  'use strict';
  var csrfMeta = document.querySelector('meta[name="crm-csrf"]');
  var CSRF = csrfMeta ? csrfMeta.getAttribute('content') : '';

  function toast(message, kind) {
    var host = document.querySelector('.crm-toasts');
    if (!host) {
      host = document.createElement('div');
      host.className = 'crm-toasts';
      document.body.appendChild(host);
    }
    var el = document.createElement('div');
    el.className = 'crm-toast ' + (kind || 'ok');
    el.textContent = message;
    host.appendChild(el);
    setTimeout(function () { el.remove(); }, 4200);
  }
  window.crmToast = toast;

  /* ---- public form tabs ---- */
  document.querySelectorAll('[data-crm-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('[data-crm-tab]').forEach(function (b) {
        b.classList.toggle('on', b === btn);
      });
      document.querySelectorAll('[data-crm-panel]').forEach(function (p) {
        p.classList.toggle('on', p.getAttribute('data-crm-panel') === btn.getAttribute('data-crm-tab'));
      });
      history.replaceState(null, '', '#' + btn.getAttribute('data-crm-tab'));
    });
  });
  var hash = (location.hash || '').slice(1);
  if (hash) {
    var start = document.querySelector('[data-crm-tab="' + hash + '"]');
    if (start) start.click();
  }

  /* ---- kanban drag & drop (fetch, select fallback stays) ---- */
  var dragged = null;
  document.querySelectorAll('.crm-deal[draggable="true"]').forEach(function (card) {
    card.addEventListener('dragstart', function (ev) {
      dragged = card;
      card.classList.add('dragging');
      ev.dataTransfer.setData('text/plain', card.getAttribute('data-deal-id') || '');
      ev.dataTransfer.effectAllowed = 'move';
    });
    card.addEventListener('dragend', function () {
      card.classList.remove('dragging');
      document.querySelectorAll('.crm-col').forEach(function (c) { c.classList.remove('drag-over'); });
    });
  });
  document.querySelectorAll('.crm-col[data-stage]').forEach(function (col) {
    col.addEventListener('dragover', function (ev) {
      ev.preventDefault();
      col.classList.add('drag-over');
    });
    col.addEventListener('dragleave', function () { col.classList.remove('drag-over'); });
    col.addEventListener('drop', function (ev) {
      ev.preventDefault();
      col.classList.remove('drag-over');
      if (!dragged) return;
      var dealId = dragged.getAttribute('data-deal-id');
      var stage = col.getAttribute('data-stage');
      if (!dealId || dragged.getAttribute('data-stage') === stage) return;
      var card = dragged;
      var body = new URLSearchParams({
        action: 'move_deal', deal_id: dealId, stage: stage, csrf: CSRF, ajax: '1'
      });
      fetch('admin.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'fetch' },
        body: body.toString(),
        credentials: 'same-origin'
      }).then(function (r) { return r.json(); }).then(function (data) {
        if (data && data.ok) {
          card.setAttribute('data-stage', stage);
          var empty = col.querySelector('.crm-empty');
          if (empty) empty.remove();
          col.appendChild(card);
          var sel = card.querySelector('select[name="stage"]');
          if (sel) sel.value = stage;
          toast(data.message || 'Moved', 'ok');
          refreshColumnTotals();
        } else {
          toast((data && data.message) || 'Move failed', 'err');
        }
      }).catch(function () {
        toast('Network error — use the stage menu on the card.', 'err');
      });
      dragged = null;
    });
  });
  function refreshColumnTotals() {
    document.querySelectorAll('.crm-col[data-stage]').forEach(function (col) {
      var cards = col.querySelectorAll('.crm-deal');
      var sum = 0;
      cards.forEach(function (c) { sum += parseFloat(c.getAttribute('data-value') || '0'); });
      var head = col.querySelector('.crm-col-total');
      if (head) {
        head.textContent = cards.length + ' · $' + sum.toLocaleString(undefined, { maximumFractionDigits: 0 });
      }
    });
  }

  /* ---- live table filter (leads / deals / subscribers) ---- */
  document.querySelectorAll('[data-crm-filter]').forEach(function (input) {
    var target = document.querySelector(input.getAttribute('data-crm-filter'));
    if (!target) return;
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      target.querySelectorAll('tbody tr, .crm-deal').forEach(function (row) {
        row.style.display = row.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : '';
      });
    });
  });

  /* ---- confirm dangerous submits ---- */
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  /* ---- quotation builder: add/remove rows + live totals ---- */
  var itemsTable = document.querySelector('[data-quote-items]');
  function quoteTotals() {
    if (!itemsTable) return;
    var subtotal = 0;
    itemsTable.querySelectorAll('tbody tr').forEach(function (row) {
      var qty = parseFloat((row.querySelector('[name="item_qty[]"]') || {}).value || '0');
      var price = parseFloat((row.querySelector('[name="item_price[]"]') || {}).value || '0');
      var disc = parseFloat((row.querySelector('[name="item_disc[]"]') || {}).value || '0');
      var net = qty * price * (1 - Math.min(100, Math.max(0, disc)) / 100);
      subtotal += net;
      var cell = row.querySelector('[data-line-total]');
      if (cell) cell.textContent = '$' + net.toFixed(2);
    });
    var dPct = parseFloat((document.querySelector('[name="discount_pct"]') || {}).value || '0');
    var tPct = parseFloat((document.querySelector('[name="tax_pct"]') || {}).value || '0');
    var discount = subtotal * Math.min(100, Math.max(0, dPct)) / 100;
    var tax = (subtotal - discount) * Math.min(100, Math.max(0, tPct)) / 100;
    var set = function (name, val) {
      var el = document.querySelector('[data-total="' + name + '"]');
      if (el) el.textContent = '$' + val.toFixed(2);
    };
    set('subtotal', subtotal);
    set('discount', discount);
    set('tax', tax);
    set('total', subtotal - discount + tax);
  }
  if (itemsTable) {
    itemsTable.addEventListener('input', quoteTotals);
    document.querySelectorAll('[name="discount_pct"],[name="tax_pct"]').forEach(function (el) {
      el.addEventListener('input', quoteTotals);
    });
    var addBtn = document.querySelector('[data-add-item]');
    if (addBtn) {
      addBtn.addEventListener('click', function () {
        var body = itemsTable.querySelector('tbody');
        var first = body.querySelector('tr');
        if (!first) return;
        var row = first.cloneNode(true);
        row.querySelectorAll('input').forEach(function (i) {
          i.value = i.name === 'item_qty[]' ? '1' : (i.name === 'item_disc[]' ? '0' : '');
        });
        body.appendChild(row);
        quoteTotals();
      });
    }
    itemsTable.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-remove-item]');
      if (!btn) return;
      var rows = itemsTable.querySelectorAll('tbody tr');
      if (rows.length > 1) btn.closest('tr').remove();
      quoteTotals();
    });
    quoteTotals();
  }

  /* ---- funnel chart on canvas (no library) ---- */
  var canvas = document.querySelector('canvas[data-funnel]');
  if (canvas && canvas.getContext) {
    var rows = [];
    try { rows = JSON.parse(canvas.getAttribute('data-funnel') || '[]'); } catch (e) { rows = []; }
    var dpr = window.devicePixelRatio || 1;
    var W = canvas.clientWidth || 640, H = Math.max(220, rows.length * 52);
    canvas.width = W * dpr; canvas.height = H * dpr;
    canvas.style.height = H + 'px';
    var ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);
    var rtl = document.documentElement.dir === 'rtl';
    var max = rows.reduce(function (m, r) { return Math.max(m, r.reached || 0); }, 1);
    rows.forEach(function (r, i) {
      var y = 14 + i * 52;
      var w = Math.max(46, (W - 190) * (r.reached || 0) / max);
      var x = rtl ? W - 130 - w : 130;
      var grad = ctx.createLinearGradient(x, y, x + w, y);
      grad.addColorStop(0, '#e8102e');
      grad.addColorStop(1, i === rows.length - 1 ? '#3ddc84' : '#c9a227');
      ctx.fillStyle = grad;
      ctx.beginPath();
      if (ctx.roundRect) ctx.roundRect(x, y, w, 34, 9); else ctx.rect(x, y, w, 34);
      ctx.fill();
      ctx.fillStyle = '#c9ccd4';
      ctx.font = '600 13px "Segoe UI", Tahoma, sans-serif';
      ctx.textAlign = rtl ? 'right' : 'left';
      ctx.fillText(r.label || r.stage, rtl ? W - 12 : 12, y + 22);
      ctx.fillStyle = '#fff';
      ctx.textAlign = 'center';
      ctx.fillText(String(r.reached) + ' · ' + r.overall + '%', x + w / 2, y + 22);
    });
  }

  /* ---- flash message -> toast ---- */
  var flash = document.querySelector('[data-crm-flash]');
  if (flash) toast(flash.textContent.trim(), flash.getAttribute('data-crm-flash') || 'ok');
})();
