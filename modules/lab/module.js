/* Mechavision Lab — browser tools.
 * Everything here is a DEMO / SIMULATION unless stated otherwise:
 *  - detection demo: synthetic scene, simulated boxes (no AI model)
 *  - sensor dashboard: simulated data (no real sensor connected)
 *  - robot arm: IK math simulation (no real robot control)
 *  - annotation + checkerboard + calculators: real client-side tools,
 *    images never leave the browser.
 * Math mirrors lib.php (IK, FOV, IoU, PRF, thresholds). */
(function () {
  'use strict';
  var S = window.LAB_STRINGS || {};
  var RED = '#e8102e', RED2 = '#ff2b47', SILVER = '#c9ccd4', DIM = '#8a8f9c';
  var GREEN = '#2ecc71', AMBER = '#f5a623', CYAN = '#39c2d7';

  function $(id) { return document.getElementById(id); }
  function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }
  function fmt(v, d) { return Number(v).toFixed(d == null ? 2 : d); }
  function normAngle(a) {
    while (a > Math.PI) a -= 2 * Math.PI;
    while (a <= -Math.PI) a += 2 * Math.PI;
    return a;
  }
  /* Pointer position in canvas pixel coordinates (handles CSS scaling). */
  function canvasPos(canvas, ev) {
    var r = canvas.getBoundingClientRect();
    var cx = (ev.touches ? ev.touches[0].clientX : ev.clientX);
    var cy = (ev.touches ? ev.touches[0].clientY : ev.clientY);
    return {
      x: (cx - r.left) * canvas.width / r.width,
      y: (cy - r.top) * canvas.height / r.height
    };
  }
  function download(name, blob) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 400);
  }

  /* ============================================================ detection
   * Simulated detector over a synthetic scene: moving shapes get boxes
   * with jitter + confidence, filtered by the threshold slider. This
   * shows the SHAPE of detector output; no model runs. */
  (function detection() {
    var canvas = $('detCanvas');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    var running = true, speed = 1, confMin = 0.5;
    var classes = [
      { name: 'person', color: RED2 }, { name: 'car', color: CYAN },
      { name: 'box', color: AMBER }, { name: 'helmet', color: GREEN },
      { name: 'tool', color: '#b78bff' }
    ];
    var objs = [];
    for (var i = 0; i < 7; i++) {
      objs.push({
        cls: classes[i % classes.length],
        x: 60 + Math.random() * (canvas.width - 220),
        y: 60 + Math.random() * (canvas.height - 180),
        w: 46 + Math.random() * 90, h: 40 + Math.random() * 80,
        vx: (Math.random() - 0.5) * 1.6, vy: (Math.random() - 0.5) * 1.1,
        phase: Math.random() * Math.PI * 2
      });
    }
    var frames = 0, fpsT = performance.now(), last = performance.now();

    function drawScene(now) {
      var W = canvas.width, H = canvas.height;
      var g = ctx.createLinearGradient(0, 0, 0, H);
      g.addColorStop(0, '#101016'); g.addColorStop(1, '#1a1a22');
      ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
      /* floor grid, perspective-ish */
      ctx.strokeStyle = 'rgba(201,204,212,0.12)'; ctx.lineWidth = 1;
      for (var gx = 0; gx <= W; gx += 60) {
        ctx.beginPath(); ctx.moveTo(gx, H * 0.62); ctx.lineTo(gx + (gx - W / 2) * 0.35, H); ctx.stroke();
      }
      for (var gy = 0; gy < 6; gy++) {
        var y = H * 0.62 + Math.pow(gy / 5, 1.6) * H * 0.38;
        ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke();
      }
      ctx.fillStyle = 'rgba(232,16,46,0.85)';
      ctx.font = 'bold 13px system-ui'; ctx.textAlign = 'left';
      ctx.fillText('◉ ' + (S.simulated || 'SIMULATED'), 12, 22);
      ctx.fillStyle = DIM; ctx.font = '11px system-ui';
      ctx.fillText(new Date().toLocaleTimeString(), W - 76, 22);

      var shown = [];
      objs.forEach(function (o) {
        /* the "object" itself: a simple shaded shape */
        ctx.fillStyle = o.cls.color + '33';
        ctx.strokeStyle = o.cls.color; ctx.lineWidth = 1.5;
        ctx.beginPath();
        if (o.cls.name === 'person') {
          ctx.arc(o.x + o.w / 2, o.y + o.h * 0.22, o.w * 0.2, 0, 7);
          ctx.moveTo(o.x + o.w / 2, o.y + o.h * 0.42);
          ctx.lineTo(o.x + o.w / 2, o.y + o.h * 0.75);
          ctx.moveTo(o.x + o.w * 0.25, o.y + o.h);
          ctx.lineTo(o.x + o.w / 2, o.y + o.h * 0.75);
          ctx.lineTo(o.x + o.w * 0.75, o.y + o.h);
        } else if (o.cls.name === 'car') {
          ctx.rect(o.x, o.y + o.h * 0.35, o.w, o.h * 0.45);
          ctx.rect(o.x + o.w * 0.2, o.y, o.w * 0.55, o.h * 0.38);
        } else {
          ctx.rect(o.x + 4, o.y + 4, o.w - 8, o.h - 8);
        }
        ctx.fill(); ctx.stroke();

        /* simulated detection: jittered box + oscillating confidence */
        var conf = 0.55 + 0.42 * (0.5 + 0.5 * Math.sin(now / 900 + o.phase));
        if (conf < confMin) return;
        var jx = Math.sin(now / 130 + o.phase) * 2.5;
        var jy = Math.cos(now / 170 + o.phase) * 2.5;
        var bx = o.x + jx, by = o.y + jy;
        ctx.strokeStyle = RED; ctx.lineWidth = 2;
        ctx.strokeRect(bx, by, o.w, o.h);
        /* corner ticks */
        ctx.strokeStyle = RED2; ctx.lineWidth = 3;
        [[bx, by, 1, 1], [bx + o.w, by, -1, 1], [bx, by + o.h, 1, -1], [bx + o.w, by + o.h, -1, -1]]
          .forEach(function (c) {
            ctx.beginPath();
            ctx.moveTo(c[0] + 14 * c[2], c[1]); ctx.lineTo(c[0], c[1]);
            ctx.lineTo(c[0], c[1] + 14 * c[3]); ctx.stroke();
          });
        var label = o.cls.name + ' ' + fmt(conf, 2);
        ctx.font = 'bold 12px system-ui';
        var tw = ctx.measureText(label).width + 10;
        ctx.fillStyle = RED;
        ctx.fillRect(bx, by - 18, tw, 18);
        ctx.fillStyle = '#fff';
        ctx.fillText(label, bx + 5, by - 5);
        shown.push(label);
      });
      $('detCount').textContent = shown.length;
      $('detList').textContent = shown.join(' · ');
    }

    function step(now) {
      var dt = Math.min(50, now - last); last = now;
      if (running) {
        objs.forEach(function (o) {
          o.x += o.vx * speed * dt / 16.7;
          o.y += o.vy * speed * dt / 16.7;
          if (o.x < 8 || o.x + o.w > canvas.width - 8) o.vx *= -1;
          if (o.y < 30 || o.y + o.h > canvas.height - 8) o.vy *= -1;
          o.x = clamp(o.x, 8, canvas.width - o.w - 8);
          o.y = clamp(o.y, 30, canvas.height - o.h - 8);
        });
        drawScene(now);
        frames++;
        if (now - fpsT >= 1000) {
          $('detFps').textContent = frames;
          frames = 0; fpsT = now;
        }
      }
      requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
    $('detToggle').addEventListener('click', function () {
      running = !running;
      this.textContent = running ? '❚❚' : '▶';
      if (!running) drawScene(performance.now());
    });
    $('detSpeed').addEventListener('input', function () { speed = parseFloat(this.value); });
    $('detConf').addEventListener('input', function () {
      confMin = parseFloat(this.value);
      $('detConfVal').textContent = fmt(confMin, 2);
      if (!running) drawScene(performance.now());
    });
  })();

  /* ====================================================== model/dataset filter */
  function filterRows(searchId, taskId, rowSelector, emptyId, sortId) {
    var search = $(searchId), task = $(taskId);
    if (!search) return;
    function apply() {
      var q = search.value.trim().toLowerCase();
      var tv = task ? task.value : '';
      var rows = Array.prototype.slice.call(document.querySelectorAll(rowSelector));
      var visible = 0;
      rows.forEach(function (r) {
        var ok = (!tv || r.dataset.task === tv) &&
                 (!q || (r.dataset.name || '').indexOf(q) !== -1);
        r.style.display = ok ? '' : 'none';
        if (ok) visible++;
      });
      var empty = $(emptyId);
      if (empty) empty.hidden = visible !== 0;
      if (sortId && $(sortId)) {
        var key = $(sortId).value;
        var parent = rows.length ? rows[0].parentNode : null;
        if (parent) {
          rows.sort(function (a, b) {
            if (key === 'name') return (a.dataset.name || '').localeCompare(b.dataset.name || '');
            if (key === 'latency' || key === 'params') {
              return parseFloat(a.dataset[key]) - parseFloat(b.dataset[key]);
            }
            return parseFloat(b.dataset[key]) - parseFloat(a.dataset[key]);
          }).forEach(function (r) { parent.appendChild(r); });
        }
      }
    }
    search.addEventListener('input', apply);
    if (task) task.addEventListener('change', apply);
    if (sortId && $(sortId)) $(sortId).addEventListener('change', apply);
    apply();
  }
  filterRows('modelSearch', 'modelTask', '#modelTable tbody tr', 'modelEmpty', 'modelSort');
  filterRows('dsSearch', 'dsTask', '#dsGrid .lab-ds', 'dsEmpty', null);

  /* ============================================================ annotation
   * Real tool: image stays in the browser. Boxes are stored normalised
   * [0,1]; export COCO / YOLO / plain JSON. */
  (function annotate() {
    var canvas = $('annCanvas');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    var img = null, imgName = 'sample-scene', imgW = 960, imgH = 540;
    var boxes = [], drag = null, selected = -1;
    var palette = [RED2, CYAN, AMBER, GREEN, '#b78bff', '#ff7ab6', '#7be0a3'];

    function makeSampleScene() {
      var c = document.createElement('canvas');
      c.width = 960; c.height = 540;
      var g = c.getContext('2d');
      var grad = g.createLinearGradient(0, 0, 0, 540);
      grad.addColorStop(0, '#23232e'); grad.addColorStop(0.65, '#17171f');
      grad.addColorStop(1, '#101016');
      g.fillStyle = grad; g.fillRect(0, 0, 960, 540);
      g.fillStyle = '#2c2c38'; g.fillRect(0, 380, 960, 160);
      g.strokeStyle = 'rgba(201,204,212,.15)';
      for (var x = 0; x < 960; x += 80) {
        g.beginPath(); g.moveTo(x, 380); g.lineTo(x - 60, 540); g.stroke();
      }
      /* workshop-ish shapes to annotate */
      g.fillStyle = '#3a3a48'; g.fillRect(90, 250, 300, 130);      // bench
      g.fillStyle = '#e8102e'; g.fillRect(150, 205, 70, 45);       // red box on bench
      g.fillStyle = '#c9ccd4'; g.beginPath();                       // lamp
      g.arc(720, 150, 55, 0, 7); g.fill();
      g.fillStyle = '#39c2d7'; g.fillRect(560, 290, 180, 90);       // machine
      g.fillStyle = '#f5a623'; g.beginPath();                       // cone
      g.moveTo(830, 430); g.lineTo(875, 330); g.lineTo(920, 430); g.closePath(); g.fill();
      g.fillStyle = '#8a8f9c'; g.font = '14px system-ui';
      g.fillText('SAMPLE SCENE — draw boxes: bench / box / lamp / machine / cone', 24, 34);
      img = c; imgName = 'sample-scene'; imgW = 960; imgH = 540;
      boxes = []; selected = -1;
      sync();
    }

    function fitCanvas() {
      var maxW = 960;
      var scale = Math.min(1, maxW / imgW);
      canvas.width = Math.round(imgW * scale);
      canvas.height = Math.round(imgH * scale);
    }

    function draw() {
      fitCanvas();
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      boxes.forEach(function (b, i) { drawBox(b, i, i === selected); });
      if (drag) {
        drawBox({
          label: $('annLabel').value || 'object',
          x: Math.min(drag.x0, drag.x1) / canvas.width,
          y: Math.min(drag.y0, drag.y1) / canvas.height,
          w: Math.abs(drag.x1 - drag.x0) / canvas.width,
          h: Math.abs(drag.y1 - drag.y0) / canvas.height
        }, boxes.length, true);
      }
    }
    function drawBox(b, i, active) {
      var color = palette[i % palette.length];
      var x = b.x * canvas.width, y = b.y * canvas.height;
      var w = b.w * canvas.width, h = b.h * canvas.height;
      ctx.fillStyle = color + '22'; ctx.fillRect(x, y, w, h);
      ctx.strokeStyle = color; ctx.lineWidth = active ? 3 : 2;
      ctx.strokeRect(x, y, w, h);
      ctx.font = 'bold 12px system-ui';
      var label = b.label;
      var tw = ctx.measureText(label).width + 10;
      ctx.fillStyle = color;
      ctx.fillRect(x, Math.max(0, y - 18), tw, 18);
      ctx.fillStyle = '#0a0a0c';
      ctx.fillText(label, x + 5, Math.max(13, y - 5));
    }

    function classList() {
      var seen = [];
      boxes.forEach(function (b) { if (seen.indexOf(b.label) === -1) seen.push(b.label); });
      return seen;
    }
    function exportData() {
      var format = $('annFormat').value;
      var classes = classList();
      if (format === 'coco') {
        return {
          info: { description: 'Mechavision Lab annotation export', tool: 'modules/lab' },
          images: [{ id: 1, file_name: imgName, width: imgW, height: imgH }],
          categories: classes.map(function (c, i) { return { id: i + 1, name: c }; }),
          annotations: boxes.map(function (b, i) {
            return {
              id: i + 1, image_id: 1, category_id: classes.indexOf(b.label) + 1,
              bbox: [round2(b.x * imgW), round2(b.y * imgH),
                     round2(b.w * imgW), round2(b.h * imgH)],
              area: round2(b.w * imgW * b.h * imgH), iscrowd: 0
            };
          })
        };
      }
      if (format === 'yolo') {
        return {
          image: { file_name: imgName, width: imgW, height: imgH },
          classes: classes,
          yolo_txt: boxes.map(function (b) {
            return classes.indexOf(b.label) + ' ' +
              fmt(b.x + b.w / 2, 6) + ' ' + fmt(b.y + b.h / 2, 6) + ' ' +
              fmt(b.w, 6) + ' ' + fmt(b.h, 6);
          }).join('\n'),
          boxes: boxes
        };
      }
      return {
        image: { file_name: imgName, width: imgW, height: imgH },
        classes: classes, boxes: boxes
      };
    }
    function round2(v) { return Math.round(v * 100) / 100; }

    function sync() {
      draw();
      $('annCount').textContent = boxes.length;
      $('annImgInfo').textContent = imgName + ' · ' + imgW + '×' + imgH;
      var list = $('annList');
      list.innerHTML = '';
      if (!boxes.length) {
        var li = document.createElement('li');
        li.className = 'lab-note'; li.textContent = S.noBoxes || 'No boxes yet.';
        list.appendChild(li);
      }
      boxes.forEach(function (b, i) {
        var li = document.createElement('li');
        li.className = 'lab-box-item' + (i === selected ? ' on' : '');
        var sw = document.createElement('i');
        sw.style.background = palette[i % palette.length];
        var txt = document.createElement('span');
        txt.dir = 'ltr';
        txt.textContent = b.label + '  x=' + fmt(b.x, 3) + ' y=' + fmt(b.y, 3) +
          ' w=' + fmt(b.w, 3) + ' h=' + fmt(b.h, 3) +
          '  (' + Math.round(b.w * imgW) + '×' + Math.round(b.h * imgH) + ' px)';
        var del = document.createElement('button');
        del.type = 'button'; del.className = 'lab-btn lab-btn-danger';
        del.textContent = S.delete || 'Delete';
        del.addEventListener('click', function (ev) {
          ev.stopPropagation();
          boxes.splice(i, 1); selected = -1; sync();
        });
        li.appendChild(sw); li.appendChild(txt); li.appendChild(del);
        li.addEventListener('click', function () { selected = i; sync(); });
        list.appendChild(li);
      });
      $('annJson').value = JSON.stringify(exportData(), null, 2);
    }

    canvas.addEventListener('pointerdown', function (ev) {
      var p = canvasPos(canvas, ev);
      drag = { x0: p.x, y0: p.y, x1: p.x, y1: p.y };
      canvas.setPointerCapture(ev.pointerId);
    });
    canvas.addEventListener('pointermove', function (ev) {
      if (!drag) return;
      var p = canvasPos(canvas, ev);
      drag.x1 = clamp(p.x, 0, canvas.width);
      drag.y1 = clamp(p.y, 0, canvas.height);
      draw();
    });
    canvas.addEventListener('pointerup', function () {
      if (!drag) return;
      var x = Math.min(drag.x0, drag.x1) / canvas.width;
      var y = Math.min(drag.y0, drag.y1) / canvas.height;
      var w = Math.abs(drag.x1 - drag.x0) / canvas.width;
      var h = Math.abs(drag.y1 - drag.y0) / canvas.height;
      drag = null;
      if (w >= 0.004 && h >= 0.004) {
        boxes.push({
          label: ($('annLabel').value.trim() || 'object').slice(0, 60),
          x: round6(x), y: round6(y), w: round6(w), h: round6(h)
        });
        selected = boxes.length - 1;
      }
      sync();
    });
    function round6(v) { return Math.round(v * 1e6) / 1e6; }

    $('annFile').addEventListener('change', function () {
      var file = this.files && this.files[0];
      if (!file) return;
      var url = URL.createObjectURL(file);
      var im = new Image();
      im.onload = function () {
        img = im; imgName = file.name;
        imgW = im.naturalWidth; imgH = im.naturalHeight;
        boxes = []; selected = -1;
        URL.revokeObjectURL(url);
        sync();
      };
      im.src = url;
    });
    $('annSample').addEventListener('click', makeSampleScene);
    $('annUndo').addEventListener('click', function () {
      boxes.pop(); selected = -1; sync();
    });
    $('annClear').addEventListener('click', function () {
      boxes = []; selected = -1; sync();
    });
    $('annFormat').addEventListener('change', sync);
    $('annExport').addEventListener('click', function () {
      var data = JSON.stringify(exportData(), null, 2);
      download('annotations-' + imgName.replace(/\.[^.]+$/, '') + '.json',
        new Blob([data], { type: 'application/json' }));
    });
    document.addEventListener('keydown', function (ev) {
      if ((ev.key === 'Delete' || ev.key === 'Backspace') && selected >= 0 &&
          !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) {
        boxes.splice(selected, 1); selected = -1; sync();
      }
    });
    makeSampleScene();
  })();

  /* ============================================================ robot arm
   * Analytic IK mirrored from lib.php lab_ik_2link / lab_ik_3link.
   * Simulation for learning — controls no real robot. */
  (function arm() {
    var canvas = $('armCanvas');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    var base = { x: 150, y: canvas.height - 90 };
    var links = 3, elbowUp = true, showTrail = true;
    var lengths = [150, 120, 80];
    var angles = [0.6, -0.5, 0.3];           // relative, rad
    var target = { x: 210, y: 150 };          // world coords (y up)
    var toolAngle = 0;                        // desired EE orientation, 3-link
    var dragging = false, anim = null, trail = [];

    function fk(angs, lens) {
      var joints = [{ x: 0, y: 0 }], x = 0, y = 0, heading = 0;
      for (var i = 0; i < angs.length; i++) {
        heading += angs[i];
        x += lens[i] * Math.cos(heading);
        y += lens[i] * Math.sin(heading);
        joints.push({ x: x, y: y });
      }
      return { joints: joints, x: x, y: y, angle: heading };
    }
    function clampTarget(x, y, l1, l2) {
      var inner = Math.abs(l1 - l2), outer = l1 + l2;
      var r = Math.hypot(x, y);
      if (r < 1e-9) return { x: inner, y: 0, clamped: inner > 0 };
      if (r > outer) return { x: x * outer / r, y: y * outer / r, clamped: true };
      if (r < inner) return { x: x * inner / r, y: y * inner / r, clamped: true };
      return { x: x, y: y, clamped: false };
    }
    function ik2(x, y, l1, l2, up) {
      var inner = Math.abs(l1 - l2), outer = l1 + l2;
      var r = Math.hypot(x, y);
      var ok = r <= outer + 1e-9 && r >= inner - 1e-9;
      var t = clampTarget(x, y, l1, l2);
      var cosE = clamp((t.x * t.x + t.y * t.y - l1 * l1 - l2 * l2) / (2 * l1 * l2), -1, 1);
      var a2 = Math.acos(cosE);
      if (up) a2 = -a2;
      var a1 = Math.atan2(t.y, t.x) - Math.atan2(l2 * Math.sin(a2), l1 + l2 * Math.cos(a2));
      return { ok: ok, clamped: t.clamped, a1: normAngle(a1), a2: normAngle(a2), x: t.x, y: t.y };
    }
    function solveIK() {
      if (links === 2) {
        var s2 = ik2(target.x, target.y, lengths[0], lengths[1], elbowUp);
        angles = [s2.a1, s2.a2, angles[2]];
        return s2;
      }
      var wx = target.x - lengths[2] * Math.cos(toolAngle);
      var wy = target.y - lengths[2] * Math.sin(toolAngle);
      var s = ik2(wx, wy, lengths[0], lengths[1], elbowUp);
      angles = [s.a1, s.a2, normAngle(toolAngle - s.a1 - s.a2)];
      return s;
    }
    function toScreen(p) { return { x: base.x + p.x, y: base.y - p.y }; }
    function toWorld(px, py) { return { x: px - base.x, y: base.y - py }; }

    function draw() {
      var W = canvas.width, H = canvas.height;
      ctx.fillStyle = '#0d0d12'; ctx.fillRect(0, 0, W, H);
      /* grid */
      ctx.strokeStyle = 'rgba(201,204,212,0.08)'; ctx.lineWidth = 1;
      for (var gx = base.x % 50; gx < W; gx += 50) {
        ctx.beginPath(); ctx.moveTo(gx, 0); ctx.lineTo(gx, H); ctx.stroke();
      }
      for (var gy = base.y % 50; gy < H; gy += 50) {
        ctx.beginPath(); ctx.moveTo(0, gy); ctx.lineTo(W, gy); ctx.stroke();
      }
      /* workspace annulus */
      var reach = links === 2 ? lengths[0] + lengths[1]
        : lengths[0] + lengths[1] + lengths[2];
      ctx.strokeStyle = 'rgba(232,16,46,0.35)';
      ctx.setLineDash([6, 6]);
      ctx.beginPath(); ctx.arc(base.x, base.y, reach, 0, 7); ctx.stroke();
      var inner = links === 2 ? Math.abs(lengths[0] - lengths[1]) : 0;
      if (inner > 4) {
        ctx.beginPath(); ctx.arc(base.x, base.y, inner, 0, 7); ctx.stroke();
      }
      ctx.setLineDash([]);
      /* ground */
      ctx.strokeStyle = SILVER; ctx.lineWidth = 2;
      ctx.beginPath(); ctx.moveTo(0, base.y); ctx.lineTo(W, base.y); ctx.stroke();
      for (var hx = 10; hx < W; hx += 26) {
        ctx.beginPath(); ctx.moveTo(hx, base.y); ctx.lineTo(hx - 8, base.y + 9); ctx.stroke();
      }
      /* trail */
      if (showTrail && trail.length > 1) {
        ctx.strokeStyle = 'rgba(57,194,215,0.55)'; ctx.lineWidth = 1.5;
        ctx.beginPath();
        trail.forEach(function (p, i) {
          var s = toScreen(p);
          if (i === 0) ctx.moveTo(s.x, s.y); else ctx.lineTo(s.x, s.y);
        });
        ctx.stroke();
      }
      /* arm */
      var res = fk(angles.slice(0, links), lengths.slice(0, links));
      var pts = res.joints.map(toScreen);
      for (var i = 0; i < links; i++) {
        ctx.strokeStyle = i === 0 ? SILVER : (i === 1 ? '#9aa0ae' : RED2);
        ctx.lineWidth = 13 - i * 3;
        ctx.lineCap = 'round';
        ctx.beginPath(); ctx.moveTo(pts[i].x, pts[i].y);
        ctx.lineTo(pts[i + 1].x, pts[i + 1].y); ctx.stroke();
        ctx.strokeStyle = 'rgba(0,0,0,0.45)'; ctx.lineWidth = 2;
        ctx.beginPath(); ctx.moveTo(pts[i].x, pts[i].y);
        ctx.lineTo(pts[i + 1].x, pts[i + 1].y); ctx.stroke();
      }
      pts.forEach(function (p, i) {
        ctx.fillStyle = '#0d0d12';
        ctx.strokeStyle = i === pts.length - 1 ? RED : SILVER;
        ctx.lineWidth = 3;
        ctx.beginPath(); ctx.arc(p.x, p.y, i === 0 ? 11 : 8, 0, 7);
        ctx.fill(); ctx.stroke();
        ctx.fillStyle = RED;
        ctx.beginPath(); ctx.arc(p.x, p.y, 3, 0, 7); ctx.fill();
      });
      /* gripper hint at EE */
      var ee = pts[pts.length - 1];
      var heading = res.angle;
      ctx.strokeStyle = RED; ctx.lineWidth = 3;
      [-0.45, 0.45].forEach(function (off) {
        ctx.beginPath(); ctx.moveTo(ee.x, ee.y);
        ctx.lineTo(ee.x + 20 * Math.cos(heading + off),
                   ee.y - 20 * Math.sin(heading + off));
        ctx.stroke();
      });
      /* target crosshair */
      var tp = toScreen(target);
      ctx.strokeStyle = GREEN; ctx.lineWidth = 2;
      ctx.beginPath(); ctx.arc(tp.x, tp.y, 12, 0, 7); ctx.stroke();
      ctx.beginPath();
      ctx.moveTo(tp.x - 18, tp.y); ctx.lineTo(tp.x - 6, tp.y);
      ctx.moveTo(tp.x + 6, tp.y); ctx.lineTo(tp.x + 18, tp.y);
      ctx.moveTo(tp.x, tp.y - 18); ctx.lineTo(tp.x, tp.y - 6);
      ctx.moveTo(tp.x, tp.y + 6); ctx.lineTo(tp.x, tp.y + 18);
      ctx.stroke();
      ctx.fillStyle = 'rgba(232,16,46,0.9)';
      ctx.font = 'bold 12px system-ui'; ctx.textAlign = 'left';
      ctx.fillText('◉ IK ' + (S.simulated || 'SIMULATED'), 12, 20);

      /* readouts + slider sync */
      $('armTarget').textContent =
        '(' + fmt(target.x, 0) + ', ' + fmt(target.y, 0) + ')';
      $('armEE').textContent =
        '(' + fmt(res.x, 0) + ', ' + fmt(res.y, 0) + ') θ=' +
        fmt(res.angle * 180 / Math.PI, 0) + '°';
      for (var j = 1; j <= 3; j++) {
        $('armLenVal' + j).textContent = lengths[j - 1];
        $('armAngVal' + j).textContent = fmt(angles[j - 1] * 180 / Math.PI, 1) + '°';
        if (document.activeElement !== $('armAng' + j)) {
          $('armAng' + j).value = angles[j - 1] * 180 / Math.PI;
        }
        $('armJoint' + j).style.opacity = j <= links ? '1' : '0.35';
        $('armAng' + j).disabled = j > links;
        $('armLen' + j).disabled = j > links;
      }
      if (showTrail) {
        trail.push({ x: res.x, y: res.y });
        if (trail.length > 240) trail.shift();
      }
    }

    function refresh(fromIK) {
      var sol = null;
      if (fromIK) sol = solveIK();
      draw();
      var reachEl = $('armReach');
      if (sol) {
        reachEl.textContent = sol.ok ? ('✓ ' + (S.reachable || 'Reachable'))
          : ('✕ ' + (S.unreachable || 'Unreachable'));
        reachEl.className = 'lab-reach ' + (sol.ok ? 'ok' : 'bad');
      }
    }

    canvas.addEventListener('pointerdown', function (ev) {
      dragging = true;
      canvas.setPointerCapture(ev.pointerId);
      var p = canvasPos(canvas, ev);
      target = toWorld(p.x, p.y);
      refresh(true);
    });
    canvas.addEventListener('pointermove', function (ev) {
      if (!dragging) return;
      var p = canvasPos(canvas, ev);
      target = toWorld(p.x, p.y);
      refresh(true);
    });
    canvas.addEventListener('pointerup', function () { dragging = false; });

    $('armLinks').addEventListener('change', function () {
      links = parseInt(this.value, 10);
      trail = [];
      refresh(true);
    });
    document.querySelectorAll('input[name=armElbow]').forEach(function (r) {
      r.addEventListener('change', function () {
        elbowUp = this.value === 'up';
        refresh(true);
      });
    });
    for (var j = 1; j <= 3; j++) {
      (function (j) {
        $('armLen' + j).addEventListener('input', function () {
          lengths[j - 1] = parseFloat(this.value);
          refresh(true);
        });
        $('armAng' + j).addEventListener('input', function () {
          /* FK mode: slider sets the joint, target follows the EE. */
          angles[j - 1] = parseFloat(this.value) * Math.PI / 180;
          var res = fk(angles.slice(0, links), lengths.slice(0, links));
          target = { x: res.x, y: res.y };
          toolAngle = res.angle;
          draw();
          $('armReach').textContent = 'FK';
          $('armReach').className = 'lab-reach ok';
        });
      })(j);
    }
    $('armTrail').addEventListener('change', function () {
      showTrail = this.checked;
      if (!showTrail) trail = [];
      draw();
    });
    $('armReset').addEventListener('click', function () {
      lengths = [150, 120, 80];
      [1, 2, 3].forEach(function (j) { $('armLen' + j).value = lengths[j - 1]; });
      target = { x: 210, y: 150 }; toolAngle = 0; trail = [];
      refresh(true);
    });
    $('armAnimate').addEventListener('click', function () {
      /* Animate the target along a small pick-and-place style path. */
      if (anim) { cancelAnimationFrame(anim); anim = null; }
      var path = [
        { x: 240, y: 60 }, { x: 240, y: 190 }, { x: 60, y: 240 },
        { x: -90, y: 150 }, { x: 40, y: 90 }, { x: 210, y: 150 }
      ];
      var seg = 0, t0 = performance.now(), from = { x: target.x, y: target.y };
      function tick(now) {
        var k = clamp((now - t0) / 900, 0, 1);
        var ease = k * k * (3 - 2 * k);
        target = {
          x: from.x + (path[seg].x - from.x) * ease,
          y: from.y + (path[seg].y - from.y) * ease
        };
        refresh(true);
        if (k >= 1) {
          seg++;
          if (seg >= path.length) { anim = null; return; }
          from = { x: target.x, y: target.y };
          t0 = now;
        }
        anim = requestAnimationFrame(tick);
      }
      anim = requestAnimationFrame(tick);
    });
    refresh(true);
  })();

  /* ============================================================ sensors
   * SIMULATED data: sine drift + random walk per channel, threshold
   * lines + alerts from the sensor config rendered by PHP. */
  (function sensors() {
    var grid = $('sensorGrid');
    if (!grid || !window.LAB_SENSORS) return;
    var running = true;
    var alertsEl = $('sensorAlerts');
    var alertLog = [];

    function statusOf(s, v) {
      if ((s.critLow != null && v <= s.critLow) ||
          (s.critHigh != null && v >= s.critHigh)) return 'critical';
      if ((s.warnLow != null && v <= s.warnLow) ||
          (s.warnHigh != null && v >= s.warnHigh)) return 'warn';
      return 'normal';
    }

    var channels = window.LAB_SENSORS.map(function (s, idx) {
      var panel = document.createElement('div');
      panel.className = 'lab-panel lab-sensor';
      panel.innerHTML =
        '<div class="lab-panel-head"><h3></h3>' +
        '<span class="lab-badge-sim"></span></div>' +
        '<p class="lab-sensor-value" dir="ltr"><b>–</b> <span></span>' +
        ' <em class="lab-sensor-status"></em></p>' +
        '<canvas class="lab-canvas lab-canvas-sensor" width="520" height="170"></canvas>' +
        '<p class="lab-readout" dir="ltr"></p>' +
        '<p class="lab-note lab-sensor-loc"></p>';
      panel.querySelector('h3').textContent = s.name;
      panel.querySelector('.lab-badge-sim').textContent = S.simulated || 'SIMULATED';
      panel.querySelector('.lab-sensor-value span').textContent = s.unit;
      panel.querySelector('.lab-sensor-loc').textContent =
        (s.location || '') + ' · warn ' +
        (s.warnLow != null ? '≤' + s.warnLow + ' ' : '') +
        (s.warnHigh != null ? '≥' + s.warnHigh : '') +
        ' · crit ' +
        (s.critLow != null ? '≤' + s.critLow + ' ' : '') +
        (s.critHigh != null ? '≥' + s.critHigh : '') + ' ' + s.unit;
      grid.appendChild(panel);
      return {
        cfg: s, idx: idx, values: [], walk: 0, lastStatus: 'normal',
        canvas: panel.querySelector('canvas'),
        valueEl: panel.querySelector('.lab-sensor-value b'),
        statusEl: panel.querySelector('.lab-sensor-status'),
        statsEl: panel.querySelector('.lab-readout'),
        panel: panel
      };
    });

    function pushAlert(ch, status, value) {
      var time = new Date().toLocaleTimeString();
      alertLog.unshift({ time: time, name: ch.cfg.name, status: status,
        value: value, unit: ch.cfg.unit });
      alertLog = alertLog.slice(0, 12);
      alertsEl.innerHTML = '';
      alertLog.forEach(function (a) {
        var li = document.createElement('li');
        li.className = 'lab-alert lab-alert-' + a.status;
        li.textContent = a.time + ' — ' + a.name + ': ' + fmt(a.value, 2) +
          ' ' + a.unit + ' (' + (S[a.status] || a.status) + ')';
        alertsEl.appendChild(li);
      });
    }
    function renderAlertsEmpty() {
      if (!alertLog.length) {
        alertsEl.innerHTML = '';
        var li = document.createElement('li');
        li.className = 'lab-note';
        li.textContent = S.noAlerts || 'No alerts.';
        alertsEl.appendChild(li);
      }
    }
    renderAlertsEmpty();

    function drawChart(ch) {
      var c = ch.canvas, ctx = c.getContext('2d');
      var W = c.width, H = c.height, pad = 34;
      ctx.fillStyle = '#0d0d12'; ctx.fillRect(0, 0, W, H);
      var vals = ch.values;
      if (vals.length < 2) return;
      var lo = Math.min.apply(null, vals), hi = Math.max.apply(null, vals);
      [ch.cfg.warnLow, ch.cfg.warnHigh, ch.cfg.critLow, ch.cfg.critHigh]
        .forEach(function (v) {
          if (v != null) { lo = Math.min(lo, v); hi = Math.max(hi, v); }
        });
      var span = Math.max(1e-6, hi - lo);
      lo -= span * 0.12; hi += span * 0.12; span = hi - lo;
      function Y(v) { return H - 18 - (v - lo) / span * (H - 36); }
      function X(i) { return pad + i / 119 * (W - pad - 8); }
      /* grid + y labels */
      ctx.strokeStyle = 'rgba(201,204,212,0.1)'; ctx.fillStyle = DIM;
      ctx.font = '10px system-ui'; ctx.textAlign = 'right';
      for (var g = 0; g <= 3; g++) {
        var v = lo + span * g / 3, y = Y(v);
        ctx.beginPath(); ctx.moveTo(pad, y); ctx.lineTo(W - 8, y); ctx.stroke();
        ctx.fillText(fmt(v, Math.abs(v) < 10 ? 1 : 0), pad - 4, y + 3);
      }
      /* threshold lines */
      function line(v, color, label) {
        if (v == null) return;
        ctx.strokeStyle = color; ctx.setLineDash([5, 4]); ctx.lineWidth = 1.2;
        ctx.beginPath(); ctx.moveTo(pad, Y(v)); ctx.lineTo(W - 8, Y(v)); ctx.stroke();
        ctx.setLineDash([]);
        ctx.fillStyle = color; ctx.textAlign = 'left';
        ctx.fillText(label, pad + 3, Y(v) - 3);
      }
      line(ch.cfg.warnHigh, AMBER, S.warn || 'Warning');
      line(ch.cfg.warnLow, AMBER, S.warn || 'Warning');
      line(ch.cfg.critHigh, RED2, S.critical || 'Critical');
      line(ch.cfg.critLow, RED2, S.critical || 'Critical');
      /* series */
      var start = 120 - vals.length;
      ctx.beginPath();
      vals.forEach(function (v, i) {
        var x = X(start + i), y = Y(v);
        if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
      });
      ctx.strokeStyle = CYAN; ctx.lineWidth = 2; ctx.stroke();
      ctx.lineTo(X(119), H - 18); ctx.lineTo(X(start), H - 18);
      ctx.closePath();
      ctx.fillStyle = 'rgba(57,194,215,0.12)'; ctx.fill();
      var lastV = vals[vals.length - 1];
      ctx.fillStyle = statusOf(ch.cfg, lastV) === 'critical' ? RED2
        : statusOf(ch.cfg, lastV) === 'warn' ? AMBER : GREEN;
      ctx.beginPath(); ctx.arc(X(119), Y(lastV), 4, 0, 7); ctx.fill();
    }

    var t = 0;
    function tick() {
      if (running) {
        t += 0.5;
        channels.forEach(function (ch) {
          var s = ch.cfg;
          ch.walk += (Math.random() - 0.5) * s.amp * 0.16;
          ch.walk = clamp(ch.walk, -s.amp * 0.7, s.amp * 0.7);
          var v = s.base +
            s.amp * Math.sin(2 * Math.PI * t / s.period + ch.idx * 1.7) +
            s.amp * 0.3 * Math.sin(2 * Math.PI * t / (s.period / 5) + ch.idx) +
            ch.walk;
          ch.values.push(v);
          if (ch.values.length > 120) ch.values.shift();
          var status = statusOf(s, v);
          ch.valueEl.textContent = fmt(v, Math.abs(v) < 10 ? 2 : 1);
          ch.statusEl.textContent = S[status] || status;
          ch.statusEl.className = 'lab-sensor-status lab-status-' + status;
          ch.panel.classList.toggle('lab-sensor-warn', status === 'warn');
          ch.panel.classList.toggle('lab-sensor-crit', status === 'critical');
          if (status !== 'normal' && status !== ch.lastStatus) {
            pushAlert(ch, status, v);
          }
          ch.lastStatus = status;
          var n = ch.values.length;
          var mean = ch.values.reduce(function (a, b) { return a + b; }, 0) / n;
          ch.statsEl.textContent =
            'mean ' + fmt(mean, 2) + ' · min ' +
            fmt(Math.min.apply(null, ch.values), 2) + ' · max ' +
            fmt(Math.max.apply(null, ch.values), 2) + ' ' + s.unit +
            ' · simulated';
          drawChart(ch);
        });
      }
    }
    /* prefill so charts are not empty on load */
    for (var i = 0; i < 60; i++) tick();
    setInterval(tick, 500);
    $('sensorToggle').addEventListener('click', function () {
      running = !running;
      this.textContent = running ? '❚❚' : '▶';
    });
  })();

  /* ============================================================ checkerboard */
  (function checkerboard() {
    var canvas = $('cbCanvas');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    function draw() {
      var cols = clamp(parseInt($('cbCols').value, 10) || 9, 3, 20);
      var rows = clamp(parseInt($('cbRows').value, 10) || 6, 3, 20);
      var square = parseFloat($('cbSquare').value) || 25;
      var margin = 1; /* one white square border helps corner detection */
      var cell = Math.floor(Math.min(900 / (cols + margin * 2),
                                     600 / (rows + margin * 2)));
      canvas.width = cell * (cols + margin * 2);
      canvas.height = cell * (rows + margin * 2);
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.fillStyle = '#000000';
      for (var r = 0; r < rows; r++) {
        for (var c = 0; c < cols; c++) {
          if ((r + c) % 2 === 0) {
            ctx.fillRect((c + margin) * cell, (r + margin) * cell, cell, cell);
          }
        }
      }
      $('cbInner').textContent = (cols - 1) + '×' + (rows - 1) +
        ' · ' + fmt((cols - 1) * square, 0) + '×' + fmt((rows - 1) * square, 0) + ' mm';
      return { cols: cols, rows: rows, square: square };
    }
    ['cbCols', 'cbRows', 'cbSquare'].forEach(function (id) {
      $(id).addEventListener('input', draw);
    });
    $('cbDownload').addEventListener('click', function () {
      var cfg = draw();
      canvas.toBlob(function (blob) {
        download('checkerboard-' + cfg.cols + 'x' + cfg.rows + '-' +
          cfg.square + 'mm.png', blob);
      });
    });
    $('cbPrint').addEventListener('click', function () {
      var cfg = draw();
      var w = window.open('', '_blank');
      if (!w) return;
      w.document.write('<title>Checkerboard ' + cfg.cols + '×' + cfg.rows +
        '</title><p style="font-family:sans-serif">Checkerboard ' + cfg.cols +
        '×' + cfg.rows + ' squares · square = ' + cfg.square +
        ' mm · inner corners ' + (cfg.cols - 1) + '×' + (cfg.rows - 1) +
        ' — measure the printed square with a ruler and use the measured value.</p>' +
        '<img src="' + canvas.toDataURL('image/png') + '" style="width:100%">');
      w.document.close();
      w.focus();
      w.print();
    });
    draw();
  })();

  /* ============================================================ calculators */
  function fovDeg(focal, sensor) {
    if (focal <= 0 || sensor <= 0) return 0;
    return 2 * Math.atan(sensor / (2 * focal)) * 180 / Math.PI;
  }
  (function calculators() {
    if (!$('fovForm')) return;
    function updateFov() {
      var focal = parseFloat($('fovFocal').value) || 0;
      var sw = parseFloat($('fovSw').value) || 0;
      var sh = parseFloat($('fovSh').value) || 0;
      var dist = parseFloat($('fovDist').value) || 0;
      var imgW = parseFloat($('fovImgW').value) || 0;
      var target = parseFloat($('fovTarget').value) || 0;
      var hf = fovDeg(focal, sw), vf = fovDeg(focal, sh);
      var df = fovDeg(focal, Math.hypot(sw, sh));
      var covW = 2 * dist * Math.tan(hf * Math.PI / 360);
      var covH = 2 * dist * Math.tan(vf * Math.PI / 360);
      $('resHfov').textContent = fmt(hf, 1) + '°';
      $('resVfov').textContent = fmt(vf, 1) + '°';
      $('resDfov').textContent = fmt(df, 1) + '°';
      $('resCoverage').textContent = fmt(covW, 2) + ' × ' + fmt(covH, 2) + ' m';
      $('resGsd').textContent = imgW > 0 ? fmt(covW * 1000 / imgW, 2) + ' mm/px' : '–';
      $('resPx').textContent = covW > 0 ? fmt(target / covW * imgW, 0) + ' px' : '–';
      drawFov(hf, dist, covW);
    }
    function drawFov(hfov, dist, covW) {
      var c = $('fovCanvas');
      if (!c) return;
      var ctx = c.getContext('2d');
      var W = c.width, H = c.height;
      ctx.fillStyle = '#0d0d12'; ctx.fillRect(0, 0, W, H);
      var camX = 46, camY = H / 2, farX = W - 70;
      var half = Math.tan(clamp(hfov, 1, 170) * Math.PI / 360) * (farX - camX);
      half = Math.min(half, H / 2 - 14);
      ctx.fillStyle = 'rgba(232,16,46,0.14)';
      ctx.beginPath();
      ctx.moveTo(camX, camY);
      ctx.lineTo(farX, camY - half);
      ctx.lineTo(farX, camY + half);
      ctx.closePath(); ctx.fill();
      ctx.strokeStyle = RED; ctx.lineWidth = 2; ctx.stroke();
      /* camera body */
      ctx.fillStyle = SILVER;
      ctx.fillRect(camX - 26, camY - 14, 26, 28);
      ctx.fillStyle = RED;
      ctx.beginPath(); ctx.arc(camX - 13, camY, 6, 0, 7); ctx.fill();
      /* target plane */
      ctx.strokeStyle = CYAN; ctx.lineWidth = 3;
      ctx.beginPath(); ctx.moveTo(farX, camY - half);
      ctx.lineTo(farX, camY + half); ctx.stroke();
      ctx.fillStyle = SILVER; ctx.font = '12px system-ui'; ctx.textAlign = 'center';
      ctx.fillText(fmt(hfov, 1) + '°', camX + 52, camY + 4);
      ctx.fillText(fmt(dist, 1) + ' m', (camX + farX) / 2, H - 12);
      ctx.save();
      ctx.translate(farX + 22, camY);
      ctx.rotate(-Math.PI / 2);
      ctx.fillText(fmt(covW, 2) + ' m', 0, 0);
      ctx.restore();
    }
    ['fovFocal', 'fovSw', 'fovSh', 'fovDist', 'fovImgW', 'fovTarget']
      .forEach(function (id) { $(id).addEventListener('input', updateFov); });
    $('fovPreset').addEventListener('change', function () {
      var opt = this.options[this.selectedIndex];
      if (opt.dataset.w) {
        $('fovSw').value = opt.dataset.w;
        $('fovSh').value = opt.dataset.h;
        updateFov();
      }
    });
    updateFov();

    function updateMetrics() {
      var tp = parseFloat($('mTp').value) || 0;
      var fp = parseFloat($('mFp').value) || 0;
      var fn = parseFloat($('mFn').value) || 0;
      var p = tp + fp > 0 ? tp / (tp + fp) : 0;
      var r = tp + fn > 0 ? tp / (tp + fn) : 0;
      var f1 = p + r > 0 ? 2 * p * r / (p + r) : 0;
      $('resPrec').textContent = fmt(p, 3);
      $('resRec').textContent = fmt(r, 3);
      $('resF1').textContent = fmt(f1, 3);
    }
    ['mTp', 'mFp', 'mFn'].forEach(function (id) {
      $(id).addEventListener('input', updateMetrics);
    });
    updateMetrics();

    function parseBox(s) {
      var p = s.split(',').map(function (v) { return parseFloat(v); });
      return p.length === 4 && p.every(isFinite) ? p : null;
    }
    function updateIou() {
      var a = parseBox($('iouA').value), b = parseBox($('iouB').value);
      if (!a || !b) { $('resIou').textContent = '–'; return; }
      var iw = Math.max(0, Math.min(a[0] + a[2], b[0] + b[2]) - Math.max(a[0], b[0]));
      var ih = Math.max(0, Math.min(a[1] + a[3], b[1] + b[3]) - Math.max(a[1], b[1]));
      var inter = iw * ih;
      var union = a[2] * a[3] + b[2] * b[3] - inter;
      $('resIou').textContent = union > 0 ? fmt(inter / union, 3) : '0.000';
    }
    ['iouA', 'iouB'].forEach(function (id) {
      $(id).addEventListener('input', updateIou);
    });
    updateIou();
  })();
})();
