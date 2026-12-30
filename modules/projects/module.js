/* Mechavision projects module — kanban drag, Gantt render, live timer,
   burndown chart, confirm-before-delete, instant card filtering.
   No libraries, no CDN. Everything degrades: without JS the admin
   forms still work, and Gantt/burndown are also server-rendered. */
(function () {
  'use strict';

  var root = document.querySelector('.pm');
  if (!root) return;
  var csrf = root.getAttribute('data-csrf') || '';
  var rtl = document.documentElement.dir === 'rtl';

  /* ------------------------------------------------ confirm delete */
  root.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  /* --------------------------------------- instant public filtering */
  var search = root.querySelector('[data-pm-search]');
  if (search) {
    var cards = Array.prototype.slice.call(root.querySelectorAll('[data-pm-card]'));
    var emptyNote = root.querySelector('[data-pm-empty]');
    search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      var visible = 0;
      cards.forEach(function (card) {
        var hit = q === '' ||
          (card.getAttribute('data-pm-card') || '').toLowerCase().indexOf(q) !== -1;
        card.style.display = hit ? '' : 'none';
        if (hit) visible++;
      });
      if (emptyNote) emptyNote.style.display = visible === 0 ? '' : 'none';
    });
  }

  /* --------------------------------------------------- kanban drag */
  var board = root.querySelector('[data-pm-kanban]');
  if (board) {
    var dragged = null;

    board.querySelectorAll('.pm-kcard').forEach(function (card) {
      card.setAttribute('draggable', 'true');
      card.addEventListener('dragstart', function (event) {
        dragged = card;
        card.classList.add('dragging');
        event.dataTransfer.effectAllowed = 'move';
        try { event.dataTransfer.setData('text/plain', card.getAttribute('data-task-id')); }
        catch (e) { /* older engines */ }
      });
      card.addEventListener('dragend', function () {
        card.classList.remove('dragging');
        board.querySelectorAll('.pm-col').forEach(function (c) { c.classList.remove('over'); });
        dragged = null;
      });
    });

    board.querySelectorAll('.pm-col').forEach(function (col) {
      col.addEventListener('dragover', function (event) {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        col.classList.add('over');
        // Live insertion point: place the card where it would land.
        if (!dragged) return;
        var after = null;
        col.querySelectorAll('.pm-kcard:not(.dragging)').forEach(function (card) {
          var box = card.getBoundingClientRect();
          if (event.clientY < box.top + box.height / 2 && !after) after = card;
        });
        if (after) col.insertBefore(dragged, after);
        else col.appendChild(dragged);
      });
      col.addEventListener('dragleave', function () { col.classList.remove('over'); });
      col.addEventListener('drop', function (event) {
        event.preventDefault();
        col.classList.remove('over');
        if (!dragged) return;
        persistColumn(col);
        refreshCounts();
      });
    });

    function refreshCounts() {
      board.querySelectorAll('.pm-col').forEach(function (col) {
        var badge = col.querySelector('.count');
        if (badge) badge.textContent = col.querySelectorAll('.pm-kcard').length;
      });
    }

    /* Send the whole column order so sort_order stays gap-free. */
    function persistColumn(col) {
      var status = col.getAttribute('data-status');
      var ids = Array.prototype.map.call(
        col.querySelectorAll('.pm-kcard'),
        function (card) { return card.getAttribute('data-task-id'); }
      );
      var body = new URLSearchParams();
      body.set('action', 'kanban_move');
      body.set('csrf', csrf);
      body.set('status', status);
      body.set('ids', ids.join(','));
      fetch(window.location.pathname + window.location.search, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString(),
        credentials: 'same-origin'
      }).then(function (res) {
        if (!res.ok) throw new Error('move failed');
        col.querySelectorAll('.pm-kcard').forEach(function (card) {
          card.setAttribute('data-status', status);
        });
      }).catch(function () {
        // Server refused: reload to show the true board state.
        window.location.reload();
      });
    }
  }

  /* ---------------------------------------------------- live timer */
  var timer = root.querySelector('[data-pm-timer]');
  if (timer) {
    var clock = timer.querySelector('.clock');
    var startedAt = parseInt(timer.getAttribute('data-started'), 10) * 1000;
    var tick = function () {
      var seconds = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
      var h = Math.floor(seconds / 3600);
      var m = Math.floor((seconds % 3600) / 60);
      var s = seconds % 60;
      var pad = function (n) { return (n < 10 ? '0' : '') + n; };
      if (clock) clock.textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
    };
    tick();
    window.setInterval(tick, 1000);
  }

  /* --------------------------------------------- Gantt from JSON   */
  /* Server already renders bars; when data is present we re-render
     with a today line + critical highlighting kept in sync. */
  var ganttHost = root.querySelector('[data-pm-gantt]');
  if (ganttHost) {
    var data = null;
    try { data = JSON.parse(ganttHost.getAttribute('data-pm-gantt')); }
    catch (e) { data = null; }
    if (data && data.rows && data.rows.length) {
      ganttHost.querySelectorAll('.pm-gantt-track').forEach(function (track, i) {
        var row = data.rows[i];
        if (!row) return;
        if (data.today_pct !== null && data.today_pct !== undefined) {
          var line = document.createElement('span');
          line.className = 'pm-gantt-today';
          line.style[rtl ? 'right' : 'left'] = data.today_pct + '%';
          track.appendChild(line);
        }
        var bar = track.querySelector('.pm-gantt-bar');
        if (bar && row.critical) bar.classList.add('critical');
      });
    }
  }

  /* ---------------------------------------------- burndown chart   */
  var canvas = root.querySelector('[data-pm-burndown]');
  if (canvas && canvas.getContext) {
    var series = null;
    try { series = JSON.parse(canvas.getAttribute('data-pm-burndown')); }
    catch (e) { series = null; }
    if (series && series.length > 1) drawBurndown(canvas, series);
  }

  function drawBurndown(cv, series) {
    var ratio = window.devicePixelRatio || 1;
    var width = cv.clientWidth || 720;
    var height = cv.clientHeight || 260;
    cv.width = width * ratio;
    cv.height = height * ratio;
    var ctx = cv.getContext('2d');
    ctx.scale(ratio, ratio);

    var padL = 38, padR = 14, padT = 14, padB = 30;
    var plotW = width - padL - padR;
    var plotH = height - padT - padB;
    var maxY = 1;
    series.forEach(function (p) {
      maxY = Math.max(maxY, p.remaining, p.ideal);
    });
    maxY = Math.ceil(maxY * 1.1);

    var x = function (i) {
      var frac = series.length === 1 ? 0 : i / (series.length - 1);
      return rtl ? padL + plotW * (1 - frac) : padL + plotW * frac;
    };
    var y = function (v) { return padT + plotH * (1 - v / maxY); };

    // grid + y labels
    ctx.font = '11px system-ui, sans-serif';
    ctx.textAlign = rtl ? 'left' : 'right';
    for (var g = 0; g <= 4; g++) {
      var value = Math.round(maxY * g / 4);
      var gy = y(value);
      ctx.strokeStyle = 'rgba(255,255,255,.07)';
      ctx.beginPath(); ctx.moveTo(padL, gy); ctx.lineTo(padL + plotW, gy); ctx.stroke();
      ctx.fillStyle = '#9a9da8';
      ctx.fillText(String(value), rtl ? padL + plotW + 4 : padL - 6, gy + 4);
    }
    // x labels: first / middle / last
    ctx.textAlign = 'center';
    [0, Math.floor((series.length - 1) / 2), series.length - 1].forEach(function (i) {
      ctx.fillStyle = '#9a9da8';
      ctx.fillText(series[i].date.slice(5), x(i), height - 8);
    });

    function line(key, color, dashed) {
      ctx.beginPath();
      ctx.strokeStyle = color;
      ctx.lineWidth = 2.4;
      ctx.setLineDash(dashed ? [6, 5] : []);
      series.forEach(function (p, i) {
        if (i === 0) ctx.moveTo(x(i), y(p[key]));
        else ctx.lineTo(x(i), y(p[key]));
      });
      ctx.stroke();
      ctx.setLineDash([]);
    }
    line('ideal', '#9a9da8', true);
    line('remaining', '#ff2b47', false);

    // area under the actual line
    ctx.beginPath();
    series.forEach(function (p, i) {
      if (i === 0) ctx.moveTo(x(i), y(p.remaining));
      else ctx.lineTo(x(i), y(p.remaining));
    });
    ctx.lineTo(x(series.length - 1), y(0));
    ctx.lineTo(x(0), y(0));
    ctx.closePath();
    ctx.fillStyle = 'rgba(232,16,46,.12)';
    ctx.fill();

    // end dots
    var last = series[series.length - 1];
    ctx.beginPath();
    ctx.arc(x(series.length - 1), y(last.remaining), 4, 0, Math.PI * 2);
    ctx.fillStyle = '#ff2b47';
    ctx.fill();
  }

  /* ------------------------------------- workload bar animation    */
  root.querySelectorAll('.pm-bars .bar i').forEach(function (bar) {
    var target = bar.getAttribute('data-h');
    if (!target) return;
    bar.style.height = '3px';
    window.requestAnimationFrame(function () {
      bar.style.transition = 'height .7s ease';
      bar.style.height = target;
    });
  });

  /* ------------------------------- progress bars animate on view   */
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var bar = entry.target;
        bar.style.width = bar.getAttribute('data-w') || bar.style.width;
        io.unobserve(bar);
      });
    }, { threshold: 0.3 });
    root.querySelectorAll('.pm-progress i[data-w]').forEach(function (bar) {
      var final = bar.getAttribute('data-w');
      bar.style.width = '0%';
      bar.setAttribute('data-w', final);
      io.observe(bar);
    });
  }
})();
