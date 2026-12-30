/* Mechavision HR module.js — clock, attendance calendar, canvas charts, org chart, team filter, confirm, CSV export, leave counter. JSON text via textContent only. */
(function () {
  'use strict';
  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }
  function parseJson(node, attr) {
    try {
      return JSON.parse(node.getAttribute(attr) || 'null');
    } catch (e) {
      return null;
    }
  }
  /* ---------------------------------------------------------- live clock */
  var clock = document.querySelector('[data-hr-clock]');
  if (clock) {
    var tick = function () {
      var now = new Date();
      var pad = function (n) { return String(n).padStart(2, '0'); };
      clock.firstChild.nodeValue =
        pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
    };
    if (!clock.firstChild) clock.appendChild(document.createTextNode(''));
    tick();
    setInterval(tick, 1000);
  }
  /* ------------------------------------------------- attendance calendar */
  var cal = document.querySelector('[data-hr-calendar]');
  if (cal) {
    var data = parseJson(cal, 'data-hr-calendar') || {};
    var year = parseInt(cal.getAttribute('data-year'), 10);
    var month = parseInt(cal.getAttribute('data-month'), 10); // 1-12
    var labels = parseJson(cal, 'data-labels') || {};
    var dows = parseJson(cal, 'data-dows') ||
      ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    var weekend = parseJson(cal, 'data-weekend') || [5, 6]; // ISO Fri, Sat
    dows.forEach(function (d) { cal.appendChild(el('div', 'dow', d)); });
    var first = new Date(year, month - 1, 1);
    var daysInMonth = new Date(year, month, 0).getDate();
    // Monday-first offset: JS getDay() is Sunday-first. var offset = (first.getDay() + 6) % 7;
    for (var i = 0; i < offset; i++) {
      cal.appendChild(el('div', 'day weekend', ''));
    }
    var today = new Date();
    var todayKey = today.getFullYear() + '-' +
      String(today.getMonth() + 1).padStart(2, '0') + '-' +
      String(today.getDate()).padStart(2, '0');
    for (var day = 1; day <= daysInMonth; day++) {
      var date = new Date(year, month - 1, day);
      var isoDow = ((date.getDay() + 6) % 7) + 1;
      var key = year + '-' + String(month).padStart(2, '0') + '-' +
        String(day).padStart(2, '0');
      var cell = el('div', 'day');
      if (weekend.indexOf(isoDow) !== -1) cell.classList.add('weekend');
      if (key === todayKey) cell.classList.add('today');
      cell.appendChild(el('span', 'n', day));
      var row = data[key];
      if (row) {
        var tag = el('span', 'tag ' + row.status, labels[row.status] || row.status);
        cell.appendChild(tag);
        if (row.hours) {
          cell.appendChild(el('span', 'hrs', row.hours + 'h' +
            (row.overtime ? ' (+' + row.overtime + ' OT)' : '')));
        }
        if (row.check_in) {
          cell.title = row.check_in + (row.check_out ? ' → ' + row.check_out : '');
        }
      }
      cal.appendChild(cell);
    }
  }
  /* ------------------------------------------------------------ charts */
  var RED = '#e8102e', RED2 = '#ff2b47', SILVER = '#c9ccd4', MUTED = '#9a9da8', GREEN = '#3ddc84', AMBER = '#ffb02e', LINE = '#2c2c33';
  var PALETTE = [RED, RED2, SILVER, AMBER, GREEN, '#7d0819', MUTED, '#5a5e6a'];
  function setupCanvas(canvas) {
    var ratio = window.devicePixelRatio || 1;
    var width = canvas.clientWidth || 600;
    var height = canvas.clientHeight || 240;
    canvas.width = width * ratio;
    canvas.height = height * ratio;
    var ctx = canvas.getContext('2d');
    ctx.scale(ratio, ratio);
    ctx.font = '12px "Segoe UI", Tahoma, Arial, sans-serif';
    return { ctx: ctx, width: width, height: height };
  }
  function drawBars(canvas, series) {
    // series: [{label, value, color?}]
    var s = setupCanvas(canvas), ctx = s.ctx;
    var padL = 34, padB = 30, padT = 14, padR = 8;
    var plotW = s.width - padL - padR, plotH = s.height - padT - padB;
    var max = Math.max.apply(null, series.map(function (d) { return d.value; }).concat([1]));
    var step = Math.ceil(max / 4) || 1;
    max = step * 4;
    ctx.strokeStyle = LINE; ctx.fillStyle = MUTED; ctx.lineWidth = 1;
    for (var g = 0; g <= 4; g++) {
      var y = padT + plotH - (plotH * g / 4);
      ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(padL + plotW, y); ctx.stroke();
      ctx.textAlign = 'end';
      ctx.fillText(String(step * g), padL - 6, y + 4);
    }
    if (!series.length) return;
    var slot = plotW / series.length;
    var barW = Math.min(44, slot * 0.62);
    series.forEach(function (d, i) {
      var h = plotH * (d.value / max);
      var x = padL + slot * i + (slot - barW) / 2;
      var yTop = padT + plotH - h;
      var grad = ctx.createLinearGradient(0, yTop, 0, padT + plotH);
      grad.addColorStop(0, d.color || RED2);
      grad.addColorStop(1, d.color || '#7d0819');
      ctx.fillStyle = grad;
      ctx.beginPath();
      if (ctx.roundRect) ctx.roundRect(x, yTop, barW, Math.max(h, 2), [5, 5, 0, 0]);
      else ctx.rect(x, yTop, barW, Math.max(h, 2));
      ctx.fill();
      ctx.fillStyle = '#f2f2f4'; ctx.textAlign = 'center';
      ctx.fillText(String(d.value), x + barW / 2, yTop - 5);
      ctx.fillStyle = MUTED;
      var label = String(d.label || '');
      if (label.length > 12) label = label.slice(0, 11) + '…';
      ctx.fillText(label, x + barW / 2, s.height - 10);
    });
  }
  function drawDonut(canvas, series) {
    var s = setupCanvas(canvas), ctx = s.ctx;
    var total = series.reduce(function (a, d) { return a + d.value; }, 0);
    var cx = Math.min(s.width, s.height) / 2 + 10;
    var cy = s.height / 2;
    var radius = Math.min(s.width, s.height) / 2 - 16;
    if (total <= 0) {
      ctx.strokeStyle = LINE; ctx.lineWidth = 22;
      ctx.beginPath(); ctx.arc(cx, cy, radius, 0, Math.PI * 2); ctx.stroke();
    } else {
      var angle = -Math.PI / 2;
      series.forEach(function (d, i) {
        if (d.value <= 0) return;
        var sweep = (d.value / total) * Math.PI * 2;
        ctx.strokeStyle = d.color || PALETTE[i % PALETTE.length];
        ctx.lineWidth = 22;
        ctx.beginPath();
        ctx.arc(cx, cy, radius, angle, angle + sweep - 0.02);
        ctx.stroke();
        angle += sweep;
      });
    }
    ctx.fillStyle = '#f2f2f4'; ctx.textAlign = 'center';
    ctx.font = '900 26px "Segoe UI", Tahoma, Arial, sans-serif';
    ctx.fillText(String(total), cx, cy + 9);
    // Legend
    ctx.font = '12px "Segoe UI", Tahoma, Arial, sans-serif';
    var lx = cx + radius + 34, ly = 26;
    series.forEach(function (d, i) {
      ctx.fillStyle = d.color || PALETTE[i % PALETTE.length];
      ctx.fillRect(lx, ly - 10, 12, 12);
      ctx.fillStyle = SILVER; ctx.textAlign = 'start';
      ctx.fillText(d.label + ' — ' + d.value, lx + 20, ly);
      ly += 24;
    });
  }
  function renderCharts() {
    document.querySelectorAll('canvas[data-hr-chart]').forEach(function (canvas) {
      var series = parseJson(canvas, 'data-series') || [];
      if (canvas.getAttribute('data-hr-chart') === 'donut') drawDonut(canvas, series);
      else drawBars(canvas, series);
    });
  }
  renderCharts();
  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(renderCharts, 180);
  });
  /* ---------------------------------------------------------- org chart */
  var org = document.querySelector('[data-hr-org]');
  if (org) {
    var tree = parseJson(org, 'data-hr-org') || [];
    var buildNode = function (node) {
      var li = el('li');
      var box = el('div', 'hr-org-node');
      if (node.color) box.style.borderTopColor = node.color;
      box.appendChild(el('div', 'hr-avatar', node.initials || '◉'));
      box.appendChild(el('b', '', node.name || ''));
      if (node.position) box.appendChild(el('span', '', node.position));
      if (node.department) box.appendChild(el('small', '', node.department));
      li.appendChild(box);
      if (node.children && node.children.length) {
        var toggle = el('button', 'hr-org-toggle', '−');
        toggle.type = 'button';
        toggle.setAttribute('aria-label', 'Collapse / expand');
        toggle.addEventListener('click', function () {
          var collapsed = li.classList.toggle('collapsed');
          toggle.textContent = collapsed ? '+' : '−';
        });
        box.appendChild(toggle);
        var ul = el('ul');
        node.children.forEach(function (child) { ul.appendChild(buildNode(child)); });
        li.appendChild(ul);
      }
      return li;
    };
    if (tree.length) {
      var rootUl = el('ul');
      tree.forEach(function (node) { rootUl.appendChild(buildNode(node)); });
      org.appendChild(rootUl);
    }
  }
  /* ---------------------------------------------- team directory filter */
  var search = document.querySelector('[data-hr-search]');
  var deptSelect = document.querySelector('[data-hr-dept-filter]');
  var cards = document.querySelectorAll('[data-hr-member]');
  var emptyMsg = document.querySelector('[data-hr-empty]');
  function applyFilter() {
    if (!cards.length) return;
    var q = search ? search.value.trim().toLowerCase() : '';
    var dept = deptSelect ? deptSelect.value : '';
    var visible = 0;
    cards.forEach(function (card) {
      var hay = (card.getAttribute('data-search') || '').toLowerCase();
      var cardDept = card.getAttribute('data-dept') || '';
      var show = (q === '' || hay.indexOf(q) !== -1) &&
                 (dept === '' || cardDept === dept);
      card.style.display = show ? '' : 'none';
      if (show) visible++;
    });
    if (emptyMsg) emptyMsg.style.display = visible === 0 ? '' : 'none';
  }
  if (search) search.addEventListener('input', applyFilter);
  if (deptSelect) deptSelect.addEventListener('change', applyFilter);
  /* ------------------------------------------------------- confirmations */
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });
  /* ----------------------------------------------------- rating sliders */
  document.querySelectorAll('input[type="range"][data-output]').forEach(function (input) {
    var out = document.getElementById(input.getAttribute('data-output'));
    if (!out) return;
    var sync = function () { out.textContent = Number(input.value).toFixed(1); };
    input.addEventListener('input', sync);
    sync();
  });
  /* ------------------------------------------------------------ printing */
  document.querySelectorAll('[data-hr-print]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });
  /* --------------------------------------------------------- CSV export */
  document.querySelectorAll('[data-hr-csv]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var table = document.getElementById(btn.getAttribute('data-hr-csv'));
      if (!table) return;
      var lines = [];
      table.querySelectorAll('tr').forEach(function (tr) {
        var cells = [];
        tr.querySelectorAll('th, td').forEach(function (td) {
          if (td.classList.contains('hr-no-csv')) return;
          var text = td.textContent.replace(/\s+/g, ' ').trim();
          cells.push('"' + text.replace(/"/g, '""') + '"');
        });
        if (cells.length) lines.push(cells.join(','));
      });
      // BOM so Excel opens Kurdish/Arabic text correctly. var blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = btn.getAttribute('data-filename') || 'hr-export.csv';
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 500);
    });
  });
  /* ------------------------------------------- leave day counter (admin) */
  var leaveForm = document.querySelector('[data-hr-leave-form]');
  if (leaveForm) {
    var start = leaveForm.querySelector('[name="start_date"]');
    var end = leaveForm.querySelector('[name="end_date"]');
    var half = leaveForm.querySelector('[name="half_day"]');
    var out = leaveForm.querySelector('[data-hr-leave-days]');
    var countDays = function () {
      if (!start.value || !end.value || !out) return;
      var a = new Date(start.value + 'T00:00:00');
      var b = new Date(end.value + 'T00:00:00');
      if (isNaN(a) || isNaN(b) || b < a) { out.textContent = '0'; return; }
      if (half && half.checked && start.value === end.value) {
        var dow = a.getDay(); // 5 = Fri, 6 = Sat
        out.textContent = (dow === 5 || dow === 6) ? '0' : '0.5';
        return;
      }
      var days = 0;
      for (var d = new Date(a); d <= b; d.setDate(d.getDate() + 1)) {
        var wd = d.getDay();
        if (wd !== 5 && wd !== 6) days++;
      }
      if (half && half.checked && days > 0) days -= 0.5;
      out.textContent = String(days);
    };
    [start, end, half].forEach(function (input) {
      if (input) input.addEventListener('change', countDays);
    });
    countDays();
  }
  /* ------------------------------------------------ reveal on scroll */
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.08 });
    document.querySelectorAll('.reveal').forEach(function (node) { io.observe(node); });
  } else {
    document.querySelectorAll('.reveal').forEach(function (node) {
      node.classList.add('in');
    });
  }
})();
