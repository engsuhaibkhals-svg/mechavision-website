/* Mechavision Tools — all calculators run client-side.
 * Only an explicit "Save to history" click sends a short summary to the
 * server (POST with CSRF token). Passwords / QR text / editor content are
 * never included in a saved summary.
 */
(function () {
  'use strict';

  var CFG = (typeof window !== 'undefined' && window.MV_TOOLS) || {};
  var STR = CFG.strings || {};
  var lastSummary = {};   // toolId -> plain-text summary of last result
  var lastText = {};      // toolId -> copyable text

  /* ---------------- helpers ---------------- */

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function num(id) {
    var el = $(id);
    if (!el || el.value === '' || el.value == null) return null;
    var v = parseFloat(String(el.value).replace(',', '.'));
    return isFinite(v) ? v : null;
  }
  function req(id) {
    var v = num(id);
    if (v === null) throw new Error(STR.invalid || 'Invalid input');
    return v;
  }
  function val(id) { var el = $(id); return el ? el.value : ''; }
  function fmt(v, digits) {
    if (v === null || v === undefined || !isFinite(v)) return '—';
    var d = digits === undefined ? 6 : digits;
    if (v !== 0 && (Math.abs(v) >= 1e9 || Math.abs(v) < 1e-4)) {
      return v.toExponential(4).replace('e+', '×10^').replace('e', '×10^');
    }
    var s = Number(v.toPrecision(d)).toString();
    return s;
  }
  function rows(pairs) {
    var html = '<dl class="out-rows">';
    var text = [];
    pairs.forEach(function (p) {
      html += '<div><dt>' + esc(p[0]) + '</dt><dd dir="ltr">' + esc(p[1]) + '</dd></div>';
      text.push(p[0] + ': ' + p[1]);
    });
    html += '</dl>';
    return { html: html, text: text.join(' · ') };
  }
  function need(cond) { if (!cond) throw new Error(STR.invalid || 'Invalid input'); }

  /* ---------------- electrical ---------------- */

  function calcOhm() {
    var v = num('ohm-v'), i = num('ohm-i'), r = num('ohm-r'), p = num('ohm-p');
    var known = [v, i, r, p].filter(function (x) { return x !== null; }).length;
    need(known >= 2);
    [v, i, r, p].forEach(function (x) { need(x === null || x >= 0); });
    if (v !== null && i !== null) { /* both known */ }
    else if (v !== null && r !== null) { need(r > 0); i = v / r; }
    else if (v !== null && p !== null) { need(v > 0); i = p / v; }
    else if (i !== null && r !== null) { v = i * r; }
    else if (i !== null && p !== null) { need(i > 0); v = p / i; }
    else if (r !== null && p !== null) { need(r > 0); i = Math.sqrt(p / r); v = i * r; }
    if (i !== 0) r = v / i;
    p = v * i;
    return rows([
      ['V', fmt(v) + ' V'], ['I', fmt(i) + ' A (' + fmt(i * 1000, 5) + ' mA)'],
      ['R', fmt(r) + ' Ω'], ['P', fmt(p) + ' W']
    ]);
  }

  function calcDivider() {
    var vin = req('divider-vin'), r1 = req('divider-r1');
    var r2 = num('divider-r2'), target = num('divider-vout');
    if (r2 === null && target !== null) {
      need(target >= 0 && target < Math.abs(vin) && r1 > 0);
      r2 = r1 * target / (vin - target);
    }
    need(r2 !== null && r1 >= 0 && r2 >= 0 && r1 + r2 > 0);
    var current = vin / (r1 + r2);
    var vout = vin * r2 / (r1 + r2);
    return rows([
      ['Vout', fmt(vout) + ' V'], ['R2', fmt(r2) + ' Ω'],
      ['I', fmt(current * 1000, 5) + ' mA'],
      ['P(R1)', fmt(current * current * r1 * 1000, 5) + ' mW'],
      ['P(R2)', fmt(current * current * r2 * 1000, 5) + ' mW'],
      ['Ratio', fmt(r2 / (r1 + r2), 5)]
    ]);
  }

  function nearestE12(value) {
    var base = [1.0, 1.2, 1.5, 1.8, 2.2, 2.7, 3.3, 3.9, 4.7, 5.6, 6.8, 8.2];
    var decade = Math.floor(Math.log10(value));
    for (var d = decade; d <= decade + 1; d++) {
      for (var k = 0; k < base.length; k++) {
        var c = base[k] * Math.pow(10, d);
        if (c >= value * 0.999999) return c;
      }
    }
    return Math.pow(10, decade + 1);
  }

  function calcLed() {
    var vs = req('led-vs'), vf = req('led-vf'), ma = req('led-ma');
    need(ma > 0 && vs > vf);
    var i = ma / 1000;
    var r = (vs - vf) / i;
    var pRes = (vs - vf) * i;
    var rating = pRes <= 0.125 ? '1/8 W' : pRes <= 0.25 ? '1/4 W'
      : pRes <= 0.5 ? '1/2 W' : pRes <= 1 ? '1 W' : fmt(Math.ceil(pRes * 2) / 2) + ' W';
    return rows([
      ['R', fmt(r) + ' Ω'], ['E12 →', fmt(nearestE12(r)) + ' Ω'],
      ['P(resistor)', fmt(pRes * 1000, 5) + ' mW → use ' + rating],
      ['P(LED)', fmt(vf * i * 1000, 5) + ' mW']
    ]);
  }

  /* Resistor colour codes */
  var COLOURS = {
    black:  { digit: 0, mult: 1,       tol: null, tempco: null, hex: '#111111' },
    brown:  { digit: 1, mult: 10,      tol: 1,    tempco: 100,  hex: '#7b3f16' },
    red:    { digit: 2, mult: 100,     tol: 2,    tempco: 50,   hex: '#d32f2f' },
    orange: { digit: 3, mult: 1000,    tol: null, tempco: 15,   hex: '#ef7d1a' },
    yellow: { digit: 4, mult: 10000,   tol: null, tempco: 25,   hex: '#f7c948' },
    green:  { digit: 5, mult: 100000,  tol: 0.5,  tempco: 20,   hex: '#2e9e4f' },
    blue:   { digit: 6, mult: 1e6,     tol: 0.25, tempco: 10,   hex: '#2456c8' },
    violet: { digit: 7, mult: 1e7,     tol: 0.1,  tempco: 5,    hex: '#7d3fc9' },
    grey:   { digit: 8, mult: 1e8,     tol: 0.05, tempco: null, hex: '#8a8f98' },
    white:  { digit: 9, mult: 1e9,     tol: null, tempco: null, hex: '#f5f5f5' },
    gold:   { digit: null, mult: 0.1,  tol: 5,    tempco: null, hex: '#c9a227' },
    silver: { digit: null, mult: 0.01, tol: 10,   tempco: null, hex: '#c0c4cc' }
  };

  function formatOhms(ohms) {
    if (ohms >= 1e6) return fmt(ohms / 1e6, 5) + ' MΩ';
    if (ohms >= 1000) return fmt(ohms / 1000, 5) + ' kΩ';
    return fmt(ohms, 5) + ' Ω';
  }

  function resistorBands() {
    var n = parseInt(val('resistor-bands') || '4', 10);
    var bands = [];
    for (var k = 1; k <= n; k++) bands.push(val('resistor-band' + k));
    return bands;
  }

  function paintResistor() {
    var bands = resistorBands();
    var body = $('resistor-body');
    if (!body) return;
    body.innerHTML = bands.map(function (b) {
      var c = COLOURS[b] || COLOURS.black;
      return '<span class="rband" style="background:' + c.hex + '" title="' + esc(b) + '"></span>';
    }).join('');
    for (var k = 1; k <= 6; k++) {
      var wrap = $('resistor-bandwrap' + k);
      if (wrap) wrap.style.display = k <= bands.length ? '' : 'none';
    }
  }

  function calcResistor() {
    var bands = resistorBands();
    var digitCount = bands.length === 4 ? 2 : 3;
    var value = 0;
    for (var k = 0; k < digitCount; k++) {
      var d = COLOURS[bands[k]] && COLOURS[bands[k]].digit;
      need(d !== null && d !== undefined);
      value = value * 10 + d;
    }
    var mult = COLOURS[bands[digitCount]].mult;
    var tol = COLOURS[bands[digitCount + 1]].tol;
    need(mult !== null && tol !== null);
    var ohms = value * mult;
    var pairs = [
      ['R', formatOhms(ohms) + '  (' + fmt(ohms) + ' Ω)'],
      ['±', fmt(tol, 4) + ' %'],
      ['Min', formatOhms(ohms * (1 - tol / 100))],
      ['Max', formatOhms(ohms * (1 + tol / 100))]
    ];
    if (bands.length === 6) {
      var tc = COLOURS[bands[5]].tempco;
      need(tc !== null);
      pairs.push(['Tempco', tc + ' ppm/K']);
    }
    paintResistor();
    return rows(pairs);
  }

  function wireProps(awg) {
    var diameter = 0.127 * Math.pow(92, (36 - awg) / 39);
    var area = Math.PI * diameter * diameter / 4;
    var ohmKm = 17.241 / area;
    var table = { 0: 150, 2: 115, 4: 85, 6: 65, 8: 50, 10: 40, 12: 30, 14: 25,
                  16: 18, 18: 14, 20: 11, 22: 7, 24: 3.5, 26: 2.2, 28: 1.4, 30: 0.86 };
    var amp = table[awg];
    if (amp === undefined) {
      var keys = Object.keys(table).map(Number).sort(function (a, b) { return a - b; });
      if (awg < keys[0]) amp = table[keys[0]];
      else if (awg > keys[keys.length - 1]) amp = 0.5;
      else {
        for (var k = 0; k < keys.length - 1; k++) {
          if (awg > keys[k] && awg < keys[k + 1]) {
            var f = (awg - keys[k]) / (keys[k + 1] - keys[k]);
            amp = Math.exp(Math.log(table[keys[k]]) * (1 - f) + Math.log(table[keys[k + 1]]) * f);
            break;
          }
        }
      }
    }
    return { diameter: diameter, area: area, ohmKm: ohmKm, ampacity: amp };
  }

  function calcWire() {
    var awg = Math.round(req('wire-awg'));
    need(awg >= 0 && awg <= 40);
    var w = wireProps(awg);
    var pairs = [
      ['AWG', String(awg)],
      ['Ø', fmt(w.diameter, 5) + ' mm'],
      ['Area', fmt(w.area, 5) + ' mm²'],
      ['R', fmt(w.ohmKm, 5) + ' Ω/km'],
      ['Ampacity*', fmt(w.ampacity, 4) + ' A']
    ];
    var current = num('wire-current'), length = num('wire-length');
    if (current !== null && length !== null) {
      need(current >= 0 && length >= 0);
      var drop = 2 * length * current * w.ohmKm / 1000;
      pairs.push(['Voltage drop (2×' + fmt(length, 4) + ' m)', fmt(drop, 5) + ' V']);
      pairs.push(['Load check', current <= w.ampacity ? '✓ within ampacity' : '✗ OVER ampacity']);
    }
    var out = rows(pairs);
    out.html += '<p class="tool-note">* Conservative chassis-wiring figure, single copper conductor. ' +
      'For building wiring follow your local electrical code.</p>';
    return out;
  }

  function renderWireTable() {
    var host = $('wire-table');
    if (!host) return;
    var html = '<table class="tool-table"><thead><tr><th>AWG</th><th>Ø mm</th>' +
      '<th>mm²</th><th>Ω/km</th><th>A*</th></tr></thead><tbody>';
    [8, 10, 12, 14, 16, 18, 20, 22, 24, 26, 28, 30].forEach(function (awg) {
      var w = wireProps(awg);
      html += '<tr data-awg="' + awg + '"><td>' + awg + '</td><td>' + fmt(w.diameter, 4) +
        '</td><td>' + fmt(w.area, 4) + '</td><td>' + fmt(w.ohmKm, 4) +
        '</td><td>' + fmt(w.ampacity, 3) + '</td></tr>';
    });
    host.innerHTML = html + '</tbody></table>';
    host.querySelectorAll('tr[data-awg]').forEach(function (tr) {
      tr.addEventListener('click', function () {
        var input = $('wire-awg');
        if (input) { input.value = tr.getAttribute('data-awg'); runTool('wire'); }
      });
    });
  }

  function calcBattery() {
    var cap = req('battery-cap'), load = req('battery-load');
    var eff = num('battery-eff');
    if (eff === null) eff = 100;
    need(cap > 0 && load > 0 && eff > 0 && eff <= 100);
    var hours = cap / load * eff / 100;
    var whole = Math.floor(hours);
    var minutes = Math.round((hours - whole) * 60);
    return rows([
      ['Runtime', fmt(hours, 5) + ' h  (' + whole + ' h ' + minutes + ' min)'],
      ['Days', fmt(hours / 24, 4)],
      ['Energy @3.7V', fmt(cap / 1000 * 3.7, 5) + ' Wh']
    ]);
  }

  /* ---------------- mechanical ---------------- */

  function calcTorque() {
    var t = num('torque-t'), p = num('torque-p'), rpm = num('torque-rpm');
    var known = [t, p, rpm].filter(function (x) { return x !== null; }).length;
    need(known >= 2);
    if (t !== null && rpm !== null) p = t * 2 * Math.PI * rpm / 60;
    else if (p !== null && rpm !== null) { need(rpm !== 0); t = p * 60 / (2 * Math.PI * rpm); }
    else if (p !== null && t !== null) { need(t !== 0); rpm = p * 60 / (2 * Math.PI * t); }
    return rows([
      ['Torque', fmt(t) + ' N·m'],
      ['Power', fmt(p) + ' W  (' + fmt(p / 1000, 5) + ' kW, ' + fmt(p / 745.699872, 5) + ' hp)'],
      ['Speed', fmt(rpm) + ' rpm  (' + fmt(2 * Math.PI * rpm / 60, 5) + ' rad/s)']
    ]);
  }

  function calcGear() {
    var zin = req('gear-zin'), zout = req('gear-zout'), rpm = req('gear-rpm');
    var torque = num('gear-torque') || 0;
    var eff = num('gear-eff');
    if (eff === null) eff = 100;
    need(zin > 0 && zout > 0 && eff > 0 && eff <= 100);
    var ratio = zout / zin;
    return rows([
      ['Ratio', fmt(ratio, 6) + ' : 1'],
      ['Output speed', fmt(rpm / ratio) + ' rpm'],
      ['Output torque', fmt(torque * ratio * eff / 100) + ' N·m'],
      ['Centre distance', 'module × ' + fmt((zin + zout) / 2, 5)]
    ]);
  }

  function calcBelt() {
    var din = req('belt-din'), dout = req('belt-dout'), centre = req('belt-centre');
    var rpm = num('belt-rpm') || 0;
    need(din > 0 && dout > 0 && centre > Math.abs(dout - din) / 2);
    var ratio = dout / din;
    var length = 2 * centre + Math.PI * (din + dout) / 2 +
      Math.pow(dout - din, 2) / (4 * centre);
    var wrap = 180 - 2 * Math.asin(Math.abs(dout - din) / (2 * centre)) * 180 / Math.PI;
    var pairs = [
      ['Ratio', fmt(ratio, 6) + ' : 1'],
      ['Output speed', fmt(rpm / ratio) + ' rpm'],
      ['Belt length', fmt(length) + ' mm'],
      ['Wrap (small pulley)', fmt(wrap, 5) + '°']
    ];
    if (rpm > 0) pairs.push(['Belt speed', fmt(Math.PI * din / 1000 * rpm / 60, 5) + ' m/s']);
    return rows(pairs);
  }

  function calcBeam() {
    var type = val('beam-type');
    var load = req('beam-load'), L = req('beam-length');
    var eGpa = req('beam-e'), bMm = req('beam-b'), hMm = req('beam-h');
    need(L > 0 && eGpa > 0 && bMm > 0 && hMm > 0);
    var E = eGpa * 1e9;
    var I = (bMm / 1000) * Math.pow(hMm / 1000, 3) / 12;
    var EI = E * I, delta, moment, reaction;
    switch (type) {
      case 'cantilever_point':
        delta = load * Math.pow(L, 3) / (3 * EI); moment = load * L; reaction = load; break;
      case 'cantilever_udl':
        delta = load * Math.pow(L, 4) / (8 * EI); moment = load * L * L / 2; reaction = load * L; break;
      case 'simply_point':
        delta = load * Math.pow(L, 3) / (48 * EI); moment = load * L / 4; reaction = load / 2; break;
      case 'simply_udl':
        delta = 5 * load * Math.pow(L, 4) / (384 * EI); moment = load * L * L / 8; reaction = load * L / 2; break;
      case 'fixed_point':
        delta = load * Math.pow(L, 3) / (192 * EI); moment = load * L / 8; reaction = load / 2; break;
      default: throw new Error(STR.invalid || 'Invalid beam type');
    }
    var stress = moment * (hMm / 2000) / I / 1e6;   // MPa, outer fibre
    return rows([
      ['I', fmt(I * 1e12, 5) + ' ×10⁶ mm⁴  (' + I.toExponential(3) + ' m⁴)'],
      ['Max deflection', fmt(delta * 1000, 6) + ' mm'],
      ['Span / δ', delta > 0 ? 'L/' + fmt(L / delta, 5) : '—'],
      ['Max moment', fmt(moment) + ' N·m'],
      ['Reaction', fmt(reaction) + ' N'],
      ['Bending stress', fmt(stress, 5) + ' MPa']
    ]);
  }

  function calcSpring() {
    var d = req('spring-d'), D = req('spring-D'), n = req('spring-n');
    var g = num('spring-g'); if (g === null) g = 79.3;
    var defl = num('spring-defl') || 0;
    need(d > 0 && D > d && n > 0 && g > 0);
    var rate = g * 1000 * Math.pow(d, 4) / (8 * Math.pow(D, 3) * n);
    var index = D / d;
    var wahl = (4 * index - 1) / (4 * index - 4) + 0.615 / index;
    var force = rate * defl;
    var shear = wahl * 8 * force * D / (Math.PI * Math.pow(d, 3));
    var pairs = [
      ['Rate k', fmt(rate, 6) + ' N/mm'],
      ['Spring index C', fmt(index, 5) + (index < 4 || index > 12 ? '  ⚠ outside 4–12' : '')],
      ['Solid height', fmt((n + 2) * d, 5) + ' mm']
    ];
    if (defl > 0) {
      pairs.push(['Force @ ' + fmt(defl, 4) + ' mm', fmt(force, 6) + ' N']);
      pairs.push(['Shear stress (Wahl)', fmt(shear, 5) + ' MPa']);
    }
    return rows(pairs);
  }

  /* ---------------- units ---------------- */

  var UNITS = {
    length:   { mm: 0.001, cm: 0.01, m: 1, km: 1000, in: 0.0254, ft: 0.3048, yd: 0.9144, mi: 1609.344 },
    mass:     { g: 0.001, kg: 1, t: 1000, oz: 0.028349523125, lb: 0.45359237 },
    force:    { N: 1, kN: 1000, kgf: 9.80665, lbf: 4.4482216152605 },
    pressure: { Pa: 1, kPa: 1000, MPa: 1e6, bar: 1e5, psi: 6894.757293168, atm: 101325 },
    temperature: { C: 1, F: 1, K: 1 },
    energy:   { J: 1, kJ: 1000, Wh: 3600, kWh: 3.6e6, cal: 4.184, kcal: 4184 },
    power:    { W: 1, kW: 1000, hp: 745.699872, PS: 735.49875 },
    speed:    { 'm/s': 1, 'km/h': 1 / 3.6, mph: 0.44704, kn: 0.514444 },
    torque:   { 'N·m': 1, 'N·cm': 0.01, 'kgf·m': 9.80665, 'lbf·ft': 1.355817948 }
  };

  function fillUnitSelects() {
    var cat = val('units-cat') || 'length';
    var units = Object.keys(UNITS[cat] || {});
    ['units-from', 'units-to'].forEach(function (id, idx) {
      var sel = $(id);
      if (!sel) return;
      var keep = sel.value;
      sel.innerHTML = units.map(function (u) {
        return '<option value="' + esc(u) + '">' + esc(u) + '</option>';
      }).join('');
      sel.value = units.indexOf(keep) >= 0 ? keep : units[Math.min(idx, units.length - 1)];
    });
  }

  function convertUnit(value, cat, from, to) {
    if (cat === 'temperature') {
      var c = from === 'C' ? value : from === 'F' ? (value - 32) * 5 / 9 : value - 273.15;
      return to === 'C' ? c : to === 'F' ? c * 9 / 5 + 32 : c + 273.15;
    }
    need(UNITS[cat] && UNITS[cat][from] && UNITS[cat][to]);
    return value * UNITS[cat][from] / UNITS[cat][to];
  }

  function calcUnits() {
    var value = req('units-value');
    var cat = val('units-cat'), from = val('units-from'), to = val('units-to');
    var out = convertUnit(value, cat, from, to);
    var pairs = [[fmt(value) + ' ' + from, fmt(out, 8) + ' ' + to]];
    Object.keys(UNITS[cat]).forEach(function (u) {
      if (u !== to) pairs.push([u, fmt(convertUnit(value, cat, from, u), 7)]);
    });
    return rows(pairs);
  }

  /* ---------------- PID simulator ---------------- */

  function pidSimulate(kp, ki, kd, plantK, tau, setpoint, duration, dt) {
    var steps = Math.round(duration / dt);
    var y = 0, integral = 0, prevY = 0, peak = 0;
    var samples = [];
    for (var s = 0; s <= steps; s++) {
      var error = setpoint - y;
      integral += error * dt;
      var deriv = -(y - prevY) / dt;             // derivative on measurement
      var u = kp * error + ki * integral + kd * deriv;
      samples.push({ t: s * dt, y: y, u: u });
      if (y > peak) peak = y;
      prevY = y;
      y += dt * (plantK * u - y) / tau;
      if (!isFinite(y) || Math.abs(y) > 1e9) break;
    }
    var band = Math.abs(setpoint) * 0.02;
    var settling = null;
    for (var k = samples.length - 1; k >= 0; k--) {
      if (Math.abs(samples[k].y - setpoint) > band) { settling = samples[k].t + dt; break; }
    }
    if (settling === null) settling = 0;
    var last = samples[samples.length - 1].y;
    return {
      samples: samples,
      overshoot: setpoint !== 0 ? Math.max(0, (peak - setpoint) / Math.abs(setpoint) * 100) : 0,
      settling: settling,
      steadyError: setpoint - last,
      peak: peak
    };
  }

  function drawPid(samples, setpoint, duration) {
    var canvas = $('pid-canvas');
    if (!canvas || !canvas.getContext) return;
    var dpr = window.devicePixelRatio || 1;
    var w = canvas.clientWidth || 640, h = 260;
    canvas.width = w * dpr; canvas.height = h * dpr;
    canvas.style.height = h + 'px';
    var ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);
    var padL = 44, padR = 12, padT = 14, padB = 28;
    var yMax = setpoint * 1.4, yMin = Math.min(0, setpoint * -0.2);
    samples.forEach(function (s) { if (s.y > yMax) yMax = s.y * 1.05; if (s.y < yMin) yMin = s.y * 1.05; });
    function X(t) { return padL + (w - padL - padR) * t / duration; }
    function Y(v) { return padT + (h - padT - padB) * (1 - (v - yMin) / (yMax - yMin)); }
    ctx.fillStyle = '#0b0b0d'; ctx.fillRect(0, 0, w, h);
    ctx.strokeStyle = 'rgba(192,196,204,.18)'; ctx.lineWidth = 1;
    ctx.fillStyle = '#9aa0aa'; ctx.font = '11px system-ui, sans-serif';
    for (var g = 0; g <= 4; g++) {
      var gv = yMin + (yMax - yMin) * g / 4;
      ctx.beginPath(); ctx.moveTo(padL, Y(gv)); ctx.lineTo(w - padR, Y(gv)); ctx.stroke();
      ctx.fillText(gv.toFixed(2), 6, Y(gv) + 4);
    }
    for (var gt = 0; gt <= 5; gt++) {
      var tv = duration * gt / 5;
      ctx.fillText(tv.toFixed(1) + 's', X(tv) - 10, h - 8);
    }
    // setpoint (silver dashed)
    ctx.strokeStyle = '#c0c4cc'; ctx.setLineDash([5, 4]);
    ctx.beginPath(); ctx.moveTo(padL, Y(setpoint)); ctx.lineTo(w - padR, Y(setpoint)); ctx.stroke();
    ctx.setLineDash([]);
    // ±2% band
    ctx.fillStyle = 'rgba(225,29,46,.07)';
    ctx.fillRect(padL, Y(setpoint * 1.02), w - padL - padR, Y(setpoint * 0.98) - Y(setpoint * 1.02));
    // response (Living Eye red)
    ctx.strokeStyle = '#e11d2e'; ctx.lineWidth = 2.2;
    ctx.beginPath();
    samples.forEach(function (s, idx) {
      if (idx === 0) ctx.moveTo(X(s.t), Y(s.y)); else ctx.lineTo(X(s.t), Y(s.y));
    });
    ctx.stroke();
    // control effort (dim silver, normalised to its own peak)
    var uMax = 0;
    samples.forEach(function (s) { if (Math.abs(s.u) > uMax) uMax = Math.abs(s.u); });
    if (uMax > 0) {
      ctx.strokeStyle = 'rgba(192,196,204,.45)'; ctx.lineWidth = 1.2;
      ctx.beginPath();
      samples.forEach(function (s, idx) {
        var yy = Y(yMin + (s.u / uMax) * (yMax - yMin) * 0.45);
        if (idx === 0) ctx.moveTo(X(s.t), yy); else ctx.lineTo(X(s.t), yy);
      });
      ctx.stroke();
    }
  }

  function calcPid() {
    var kp = req('pid-kp'), ki = req('pid-ki'), kd = req('pid-kd');
    var plantK = num('pid-kgain'); if (plantK === null) plantK = 1;
    var tau = num('pid-tau'); if (tau === null) tau = 1;
    var sp = num('pid-sp'); if (sp === null) sp = 1;
    need(tau > 0);
    var duration = Math.max(6, tau * 10);
    var sim = pidSimulate(kp, ki, kd, plantK, tau, sp, duration, duration / 2000);
    drawPid(sim.samples, sp, duration);
    return rows([
      ['Overshoot', fmt(sim.overshoot, 5) + ' %'],
      ['Peak', fmt(sim.peak, 6)],
      ['Settling (±2%)', sim.settling >= duration ? '> ' + fmt(duration, 4) + ' s' : fmt(sim.settling, 5) + ' s'],
      ['Steady-state error', fmt(sim.steadyError, 6)]
    ]);
  }

  /* ---------------- network / design ---------------- */

  function calcSubnet() {
    var ip = val('subnet-ip').trim();
    var prefix = Math.round(req('subnet-prefix'));
    need(prefix >= 0 && prefix <= 32);
    var parts = ip.split('.');
    need(parts.length === 4);
    var addr = 0;
    parts.forEach(function (part) {
      need(/^\d{1,3}$/.test(part));
      var octet = parseInt(part, 10);
      need(octet >= 0 && octet <= 255);
      addr = addr * 256 + octet;
    });
    var mask = prefix === 0 ? 0 : (0xFFFFFFFF << (32 - prefix)) >>> 0;
    var network = (addr & mask) >>> 0;
    var broadcast = (network | (~mask >>> 0)) >>> 0;
    function fmtIp(x) {
      return [(x >>> 24) & 255, (x >>> 16) & 255, (x >>> 8) & 255, x & 255].join('.');
    }
    var total = Math.pow(2, 32 - prefix);
    var usable = prefix >= 31 ? total : total - 2;
    var first = prefix >= 31 ? network : network + 1;
    var last = prefix >= 31 ? broadcast : broadcast - 1;
    return rows([
      ['Network', fmtIp(network) + '/' + prefix],
      ['Netmask', fmtIp(mask)],
      ['Wildcard', fmtIp(~mask >>> 0)],
      ['Broadcast', fmtIp(broadcast)],
      ['Host range', fmtIp(first >>> 0) + ' – ' + fmtIp(last >>> 0)],
      ['Total addresses', fmt(total, 10)],
      ['Usable hosts', fmt(usable, 10)]
    ]);
  }

  function gcd(a, b) { a = Math.abs(a); b = Math.abs(b); while (b) { var t = a % b; a = b; b = t; } return a || 1; }

  function calcAspect() {
    var w = req('aspect-w'), h = req('aspect-h');
    need(w > 0 && h > 0);
    var g = gcd(Math.round(w * 1000), Math.round(h * 1000));
    var pairs = [
      ['Ratio', Math.round(w * 1000) / g + ' : ' + Math.round(h * 1000) / g],
      ['Decimal', fmt(w / h, 7)],
      ['Megapixels', fmt(w * h / 1e6, 5) + ' MP']
    ];
    var newW = num('aspect-neww'), newH = num('aspect-newh');
    if (newW !== null && newW > 0) pairs.push(['Height for W=' + fmt(newW, 6), fmt(newW * h / w, 7)]);
    if (newH !== null && newH > 0) pairs.push(['Width for H=' + fmt(newH, 6), fmt(newH * w / h, 7)]);
    [[16, 9], [4, 3], [1, 1], [21, 9], [9, 16], [3, 2]].forEach(function (r) {
      if (Math.abs(w / h - r[0] / r[1]) < 0.01) pairs.push(['Common', r[0] + ':' + r[1]]);
    });
    return rows(pairs);
  }

  function hexToHsl(hex) {
    var r = parseInt(hex.slice(1, 3), 16) / 255;
    var g = parseInt(hex.slice(3, 5), 16) / 255;
    var b = parseInt(hex.slice(5, 7), 16) / 255;
    var max = Math.max(r, g, b), min = Math.min(r, g, b);
    var l = (max + min) / 2, h = 0, s = 0;
    if (max !== min) {
      var d = max - min;
      s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
      if (max === r) h = ((g - b) / d + (g < b ? 6 : 0));
      else if (max === g) h = (b - r) / d + 2;
      else h = (r - g) / d + 4;
      h *= 60;
    }
    return { h: h, s: s * 100, l: l * 100 };
  }

  function hslToHex(h, s, l) {
    h = ((h % 360) + 360) % 360; s /= 100; l /= 100;
    var c = (1 - Math.abs(2 * l - 1)) * s;
    var x = c * (1 - Math.abs((h / 60) % 2 - 1));
    var m = l - c / 2, r = 0, g = 0, b = 0;
    if (h < 60) { r = c; g = x; } else if (h < 120) { r = x; g = c; }
    else if (h < 180) { g = c; b = x; } else if (h < 240) { g = x; b = c; }
    else if (h < 300) { r = x; b = c; } else { r = c; b = x; }
    function ch(v) { return Math.round((v + m) * 255).toString(16).padStart(2, '0'); }
    return ('#' + ch(r) + ch(g) + ch(b)).toUpperCase();
  }

  function luminance(hex) {
    function ch(v) {
      var c = parseInt(v, 16) / 255;
      return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    }
    return 0.2126 * ch(hex.slice(1, 3)) + 0.7152 * ch(hex.slice(3, 5)) + 0.0722 * ch(hex.slice(5, 7));
  }

  function contrastRatio(fg, bg) {
    var l1 = luminance(fg), l2 = luminance(bg);
    if (l1 < l2) { var t = l1; l1 = l2; l2 = t; }
    return (l1 + 0.05) / (l2 + 0.05);
  }

  function swatches(list) {
    return '<div class="swatches">' + list.map(function (item) {
      var dark = contrastRatio(item.hex, '#000000') > contrastRatio(item.hex, '#FFFFFF');
      return '<button type="button" class="swatch" data-hex="' + esc(item.hex) +
        '" style="background:' + esc(item.hex) + ';color:' + (dark ? '#111' : '#fff') + '">' +
        '<span>' + esc(item.name) + '</span><strong dir="ltr">' + esc(item.hex) + '</strong></button>';
    }).join('') + '</div>';
  }

  function calcPalette() {
    var base = val('palette-base') || '#e11d2e';
    var fg = val('palette-fg') || '#ffffff';
    var bg = val('palette-bg') || '#0b0b0d';
    var hsl = hexToHsl(base);
    function at(dh, ds, dl) {
      return hslToHex(hsl.h + dh,
        Math.max(0, Math.min(100, hsl.s + (ds || 0))),
        Math.max(4, Math.min(96, hsl.l + (dl || 0))));
    }
    var groups = [
      ['Shades / tints', [-36, -24, -12, 0, 12, 24, 36].map(function (dl) {
        return { name: dl === 0 ? 'Base' : (dl > 0 ? '+' : '') + dl, hex: at(0, 0, dl) };
      })],
      ['Complementary', [{ name: 'Base', hex: base.toUpperCase() }, { name: '+180°', hex: at(180) }]],
      ['Analogous', [-40, -20, 0, 20, 40].map(function (dh) {
        return { name: (dh > 0 ? '+' : '') + dh + '°', hex: at(dh) };
      })],
      ['Triadic', [0, 120, 240].map(function (dh) {
        return { name: '+' + dh + '°', hex: at(dh) };
      })],
      ['Split-complementary', [0, 150, 210].map(function (dh) {
        return { name: '+' + dh + '°', hex: at(dh) };
      })]
    ];
    var ratio = contrastRatio(fg, bg);
    function verdict(min) { return ratio >= min ? '✓ pass' : '✗ fail'; }
    var html = groups.map(function (g) {
      return '<h4 class="swatch-title">' + esc(g[0]) + '</h4>' + swatches(g[1]);
    }).join('');
    var summary = rows([
      ['Contrast ' + fg.toUpperCase() + ' on ' + bg.toUpperCase(), fmt(ratio, 5) + ' : 1'],
      ['WCAG AA normal text (4.5)', verdict(4.5)],
      ['WCAG AA large text (3.0)', verdict(3.0)],
      ['WCAG AAA normal text (7.0)', verdict(7.0)]
    ]);
    html += '<div class="contrast-preview" style="background:' + esc(bg) + ';color:' + esc(fg) + '">' +
      'Mechavision — We build machines that see. 0123456789</div>' + summary.html;
    return { html: html, text: 'Base ' + base.toUpperCase() + ' · ' + summary.text };
  }

  /* =====================================================================
   * QR Code encoder — written from scratch for this module.
   * Byte mode, error-correction level M, versions 1–10 (auto-selected,
   * up to ~213 bytes). Galois field GF(256) with primitive polynomial
   * x^8+x^4+x^3+x^2+1 (0x11D), Reed–Solomon error correction, all eight
   * mask patterns evaluated with the four ISO penalty rules.
   * ===================================================================== */

  // version -> [ecCodewordsPerBlock, [[blockCount, dataCodewordsPerBlock], ...]]
  var QR_EC_M = {
    1: [10, [[1, 16]]],
    2: [16, [[1, 28]]],
    3: [26, [[1, 44]]],
    4: [18, [[2, 32]]],
    5: [24, [[2, 43]]],
    6: [16, [[4, 27]]],
    7: [18, [[4, 31]]],
    8: [22, [[2, 38], [2, 39]]],
    9: [22, [[3, 36], [2, 37]]],
    10: [26, [[4, 43], [1, 44]]]
  };
  var QR_ALIGNMENT = {
    1: [], 2: [6, 18], 3: [6, 22], 4: [6, 26], 5: [6, 30], 6: [6, 34],
    7: [6, 22, 38], 8: [6, 24, 42], 9: [6, 26, 46], 10: [6, 28, 50]
  };
  var QR_REMAINDER_BITS = { 1: 0, 2: 7, 3: 7, 4: 7, 5: 7, 6: 7, 7: 0, 8: 0, 9: 0, 10: 0 };

  // GF(256) exp/log tables
  var GF_EXP = new Array(512), GF_LOG = new Array(256);
  (function buildGf() {
    var x = 1;
    for (var i = 0; i < 255; i++) {
      GF_EXP[i] = x;
      GF_LOG[x] = i;
      x <<= 1;
      if (x & 0x100) x ^= 0x11D;
    }
    for (var j = 255; j < 512; j++) GF_EXP[j] = GF_EXP[j - 255];
  })();

  function gfMul(a, b) {
    return (a === 0 || b === 0) ? 0 : GF_EXP[GF_LOG[a] + GF_LOG[b]];
  }

  // Reed–Solomon generator polynomial of the given degree.
  function rsDivisor(degree) {
    var result = new Array(degree).fill(0);
    result[degree - 1] = 1;
    var root = 1;
    for (var i = 0; i < degree; i++) {
      for (var j = 0; j < result.length; j++) {
        result[j] = gfMul(result[j], root);
        if (j + 1 < result.length) result[j] ^= result[j + 1];
      }
      root = gfMul(root, 0x02);
    }
    return result;
  }

  function rsRemainder(data, divisor) {
    var result = new Array(divisor.length).fill(0);
    data.forEach(function (byte) {
      var factor = byte ^ result.shift();
      result.push(0);
      divisor.forEach(function (coef, idx) {
        result[idx] ^= gfMul(coef, factor);
      });
    });
    return result;
  }

  function qrDataCapacity(version) {
    var total = 0;
    QR_EC_M[version][1].forEach(function (g) { total += g[0] * g[1]; });
    return total;                       // data codewords
  }

  function utf8Bytes(str) {
    if (typeof TextEncoder !== 'undefined') return Array.from(new TextEncoder().encode(str));
    var encoded = unescape(encodeURIComponent(str));
    var bytes = [];
    for (var i = 0; i < encoded.length; i++) bytes.push(encoded.charCodeAt(i));
    return bytes;
  }

  // Choose the smallest version (1–10, EC M) that fits the byte payload.
  function qrChooseVersion(byteLength) {
    for (var v = 1; v <= 10; v++) {
      var lengthBits = v <= 9 ? 8 : 16;
      var needed = 4 + lengthBits + byteLength * 8;
      if (needed <= qrDataCapacity(v) * 8) return v;
    }
    return 0;
  }

  // Build the padded data codewords for byte mode.
  function qrDataCodewords(bytes, version) {
    var capacityBits = qrDataCapacity(version) * 8;
    var bits = [];
    function append(value, length) {
      for (var i = length - 1; i >= 0; i--) bits.push((value >>> i) & 1);
    }
    append(0x4, 4);                                  // byte mode indicator 0100
    append(bytes.length, version <= 9 ? 8 : 16);     // character count
    bytes.forEach(function (b) { append(b, 8); });
    var terminator = Math.min(4, capacityBits - bits.length);
    for (var t = 0; t < terminator; t++) bits.push(0);
    while (bits.length % 8 !== 0) bits.push(0);
    var pads = [0xEC, 0x11], padIdx = 0;
    while (bits.length < capacityBits) {
      append(pads[padIdx % 2], 8);
      padIdx++;
    }
    var codewords = [];
    for (var i = 0; i < bits.length; i += 8) {
      var byte = 0;
      for (var j = 0; j < 8; j++) byte = (byte << 1) | bits[i + j];
      codewords.push(byte);
    }
    return codewords;
  }

  // Split into blocks, compute EC per block, interleave data then EC.
  function qrInterleave(dataCodewords, version) {
    var ecPerBlock = QR_EC_M[version][0];
    var divisor = rsDivisor(ecPerBlock);
    var blocks = [], offset = 0;
    QR_EC_M[version][1].forEach(function (group) {
      for (var b = 0; b < group[0]; b++) {
        var data = dataCodewords.slice(offset, offset + group[1]);
        offset += group[1];
        blocks.push({ data: data, ec: rsRemainder(data, divisor) });
      }
    });
    var result = [];
    var maxData = Math.max.apply(null, blocks.map(function (b) { return b.data.length; }));
    for (var i = 0; i < maxData; i++) {
      blocks.forEach(function (b) { if (i < b.data.length) result.push(b.data[i]); });
    }
    for (var e = 0; e < ecPerBlock; e++) {
      blocks.forEach(function (b) { result.push(b.ec[e]); });
    }
    return result;
  }

  function qrFormatBits(mask) {
    var data = mask;                                 // EC level M indicator = 00
    var rem = data;
    for (var i = 0; i < 10; i++) rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
    return (((data << 10) | rem) ^ 0x5412) & 0x7FFF;
  }

  function qrVersionBits(version) {
    var rem = version;
    for (var i = 0; i < 12; i++) rem = (rem << 1) ^ ((rem >>> 11) * 0x1F25);
    return ((version << 12) | rem) & 0x3FFFF;
  }

  function qrMaskBit(mask, x, y) {
    switch (mask) {
      case 0: return (x + y) % 2 === 0;
      case 1: return y % 2 === 0;
      case 2: return x % 3 === 0;
      case 3: return (x + y) % 3 === 0;
      case 4: return (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0;
      case 5: return (x * y) % 2 + (x * y) % 3 === 0;
      case 6: return ((x * y) % 2 + (x * y) % 3) % 2 === 0;
      case 7: return ((x + y) % 2 + (x * y) % 3) % 2 === 0;
      default: return false;
    }
  }

  /**
   * Encode text into a QR module matrix.
   * @returns {{version:number,size:number,modules:boolean[][]}} modules[y][x], true = dark
   */
  function qrEncode(text) {
    var bytes = utf8Bytes(text);
    var version = qrChooseVersion(bytes.length);
    if (version === 0) throw new Error(STR.qrTooLong || 'Text too long for QR version 10-M.');
    var size = version * 4 + 17;
    var modules = [], isFunction = [];
    for (var y0 = 0; y0 < size; y0++) {
      modules.push(new Array(size).fill(false));
      isFunction.push(new Array(size).fill(false));
    }
    function setFn(x, y, dark) {
      if (x >= 0 && x < size && y >= 0 && y < size) {
        modules[y][x] = !!dark;
        isFunction[y][x] = true;
      }
    }
    // Timing patterns
    for (var i = 0; i < size; i++) {
      setFn(6, i, i % 2 === 0);
      setFn(i, 6, i % 2 === 0);
    }
    // Finder patterns with separators
    function finder(cx, cy) {
      for (var dy = -4; dy <= 4; dy++) {
        for (var dx = -4; dx <= 4; dx++) {
          var dist = Math.max(Math.abs(dx), Math.abs(dy));
          setFn(cx + dx, cy + dy, dist !== 2 && dist !== 4);
        }
      }
    }
    finder(3, 3); finder(size - 4, 3); finder(3, size - 4);
    // Alignment patterns
    var centers = QR_ALIGNMENT[version];
    centers.forEach(function (cy, yi) {
      centers.forEach(function (cx, xi) {
        var corner = (xi === 0 && yi === 0) ||
                     (xi === 0 && yi === centers.length - 1) ||
                     (xi === centers.length - 1 && yi === 0);
        if (corner) return;
        for (var dy = -2; dy <= 2; dy++) {
          for (var dx = -2; dx <= 2; dx++) {
            setFn(cx + dx, cy + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1);
          }
        }
      });
    });
    // Reserve format information areas (filled after mask selection)
    function drawFormat(mask) {
      var bits = qrFormatBits(mask);
      function bit(i) { return ((bits >>> i) & 1) !== 0; }
      for (var i = 0; i <= 5; i++) setFn(8, i, bit(i));
      setFn(8, 7, bit(6));
      setFn(8, 8, bit(7));
      setFn(7, 8, bit(8));
      for (var j = 9; j < 15; j++) setFn(14 - j, 8, bit(j));
      for (var k = 0; k < 8; k++) setFn(size - 1 - k, 8, bit(k));
      for (var m = 8; m < 15; m++) setFn(8, size - 15 + m, bit(m));
      setFn(8, size - 8, true);                       // dark module
    }
    drawFormat(0);
    // Version information (versions >= 7)
    if (version >= 7) {
      var vbits = qrVersionBits(version);
      for (var vi = 0; vi < 18; vi++) {
        var dark = ((vbits >>> vi) & 1) !== 0;
        setFn(size - 11 + vi % 3, Math.floor(vi / 3), dark);
        setFn(Math.floor(vi / 3), size - 11 + vi % 3, dark);
      }
    }
    // Data placement: zigzag in 2-column strips from bottom-right
    var codewords = qrInterleave(qrDataCodewords(bytes, version), version);
    var dataBits = [];
    codewords.forEach(function (cw) {
      for (var b = 7; b >= 0; b--) dataBits.push((cw >>> b) & 1);
    });
    for (var rb = 0; rb < QR_REMAINDER_BITS[version]; rb++) dataBits.push(0);
    var bitIdx = 0;
    for (var right = size - 1; right >= 1; right -= 2) {
      if (right === 6) right = 5;                     // skip timing column
      for (var vert = 0; vert < size; vert++) {
        for (var j2 = 0; j2 < 2; j2++) {
          var x = right - j2;
          var upward = ((right + 1) & 2) === 0;
          var y = upward ? size - 1 - vert : vert;
          if (!isFunction[y][x] && bitIdx < dataBits.length) {
            modules[y][x] = dataBits[bitIdx++] === 1;
          }
        }
      }
    }
    // Mask selection by penalty score
    function applyMask(mask) {
      for (var yy = 0; yy < size; yy++) {
        for (var xx = 0; xx < size; xx++) {
          if (!isFunction[yy][xx] && qrMaskBit(mask, xx, yy)) {
            modules[yy][xx] = !modules[yy][xx];
          }
        }
      }
    }
    var bestMask = 0, bestPenalty = Infinity;
    for (var mask = 0; mask < 8; mask++) {
      applyMask(mask);
      drawFormat(mask);
      var penalty = qrPenalty(modules, size);
      if (penalty < bestPenalty) { bestPenalty = penalty; bestMask = mask; }
      applyMask(mask);                                // undo
    }
    applyMask(bestMask);
    drawFormat(bestMask);
    return { version: version, size: size, mask: bestMask, modules: modules };
  }

  // ISO penalty rules N1–N4.
  function qrPenalty(m, size) {
    var penalty = 0, x, y, run, color;
    // Rule 1: runs of >=5 same-colour modules in rows/columns
    for (y = 0; y < size; y++) {
      run = 1; color = m[y][0];
      for (x = 1; x < size; x++) {
        if (m[y][x] === color) run++;
        else { if (run >= 5) penalty += 3 + (run - 5); run = 1; color = m[y][x]; }
      }
      if (run >= 5) penalty += 3 + (run - 5);
    }
    for (x = 0; x < size; x++) {
      run = 1; color = m[0][x];
      for (y = 1; y < size; y++) {
        if (m[y][x] === color) run++;
        else { if (run >= 5) penalty += 3 + (run - 5); run = 1; color = m[y][x]; }
      }
      if (run >= 5) penalty += 3 + (run - 5);
    }
    // Rule 2: 2x2 blocks of same colour
    for (y = 0; y < size - 1; y++) {
      for (x = 0; x < size - 1; x++) {
        if (m[y][x] === m[y][x + 1] && m[y][x] === m[y + 1][x] && m[y][x] === m[y + 1][x + 1]) {
          penalty += 3;
        }
      }
    }
    // Rule 3: finder-like pattern 1011101 with 4-module light guard
    function isFinderLike(line, i) {
      var pattern = [true, false, true, true, true, false, true];
      for (var k = 0; k < 7; k++) if (line[i + k] !== pattern[k]) return false;
      var before = i >= 4 && !line[i - 1] && !line[i - 2] && !line[i - 3] && !line[i - 4];
      var after = i + 11 <= size && !line[i + 7] && !line[i + 8] && !line[i + 9] && !line[i + 10];
      return before || after;
    }
    for (y = 0; y < size; y++) {
      for (x = 0; x + 7 <= size; x++) if (isFinderLike(m[y], x)) penalty += 40;
    }
    for (x = 0; x < size; x++) {
      var column = [];
      for (y = 0; y < size; y++) column.push(m[y][x]);
      for (y = 0; y + 7 <= size; y++) if (isFinderLike(column, y)) penalty += 40;
    }
    // Rule 4: proportion of dark modules
    var dark = 0;
    for (y = 0; y < size; y++) for (x = 0; x < size; x++) if (m[y][x]) dark++;
    var percent = dark * 100 / (size * size);
    penalty += Math.floor(Math.abs(percent - 50) / 5) * 10;
    return penalty;
  }

  function drawQr(qr) {
    var canvas = $('qr-canvas');
    if (!canvas) return;
    var quiet = 4, scale = 8;
    var total = (qr.size + quiet * 2) * scale;
    canvas.width = total; canvas.height = total;
    var ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, total, total);
    ctx.fillStyle = '#000000';
    for (var y = 0; y < qr.size; y++) {
      for (var x = 0; x < qr.size; x++) {
        if (qr.modules[y][x]) {
          ctx.fillRect((x + quiet) * scale, (y + quiet) * scale, scale, scale);
        }
      }
    }
  }

  function calcQr() {
    var text = val('qr-text');
    need(text.trim() !== '');
    var qr = qrEncode(text);
    drawQr(qr);
    var byteLen = utf8Bytes(text).length;
    return rows([
      ['Version', qr.version + '-M (' + qr.size + '×' + qr.size + ' modules)'],
      ['Payload', byteLen + ' bytes'],
      ['Mask', String(qr.mask)]
    ]);
  }

  /* ---------------- developer tools ---------------- */

  function secureRandomInt(maxExclusive) {
    var limit = Math.floor(0x100000000 / maxExclusive) * maxExclusive;
    var buf = new Uint32Array(1);
    do { crypto.getRandomValues(buf); } while (buf[0] >= limit);
    return buf[0] % maxExclusive;
  }

  function calcPassword() {
    var length = Math.round(req('password-len'));
    need(length >= 4 && length <= 128);
    var sets = [];
    if ($('password-upper') && $('password-upper').checked) sets.push('ABCDEFGHJKLMNPQRSTUVWXYZ');
    if ($('password-lower') && $('password-lower').checked) sets.push('abcdefghijkmnopqrstuvwxyz');
    if ($('password-digits') && $('password-digits').checked) sets.push('23456789');
    if ($('password-symbols') && $('password-symbols').checked) sets.push('!@#$%^&*()-_=+[]{}<>?');
    need(sets.length > 0);
    var all = sets.join('');
    var chars = [];
    // Guarantee at least one character from every selected set.
    sets.forEach(function (set) { chars.push(set[secureRandomInt(set.length)]); });
    while (chars.length < length) chars.push(all[secureRandomInt(all.length)]);
    for (var i = chars.length - 1; i > 0; i--) {          // Fisher–Yates shuffle
      var j = secureRandomInt(i + 1);
      var tmp = chars[i]; chars[i] = chars[j]; chars[j] = tmp;
    }
    var password = chars.slice(0, length).join('');
    var entropy = length * Math.log2(all.length);
    var label = entropy < 40 ? 'Weak' : entropy < 60 ? 'Fair'
      : entropy < 80 ? 'Strong' : entropy < 110 ? 'Very strong' : 'Excellent';
    var pct = Math.min(100, entropy / 128 * 100);
    var out = $('password-out');
    if (out) out.value = password;
    var result = rows([
      [(STR.strength || 'Strength'), label],
      [(STR.entropy || 'Entropy'), fmt(entropy, 5) + ' bits'],
      ['Charset', all.length + ' characters']
    ]);
    result.html = '<div class="strength"><span style="width:' + pct.toFixed(1) + '%"></span></div>' + result.html;
    result.text = password;                               // copy gives the password
    result.summary = 'Password generated (' + length + ' chars, ' + fmt(entropy, 4) + ' bits)';
    return result;
  }

  /* Markdown — escape first, then apply a safe subset. Raw HTML in the
   * source can never reach the preview, so this is XSS-safe by design. */
  function markdownToHtml(src) {
    var codeBlocks = [];
    var text = String(src).replace(/```(\w*)\n([\s\S]*?)```/g, function (m, lang, code) {
      codeBlocks.push('<pre dir="ltr"><code>' + esc(code.replace(/\n$/, '')) + '</code></pre>');
      return '\u0001' + (codeBlocks.length - 1) + '\u0001';
    });
    function inline(s) {
      s = esc(s);
      s = s.replace(/`([^`]+)`/g, '<code dir="ltr">$1</code>');
      s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
      s = s.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
      s = s.replace(/~~([^~]+)~~/g, '<del>$1</del>');
      s = s.replace(/\[([^\]]+)\]\((https?:[^)\s]+)\)/g,
        '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
      return s;
    }
    var lines = text.split('\n'), html = [], inList = null, inQuote = false;
    function closeList() { if (inList) { html.push('</' + inList + '>'); inList = null; } }
    lines.forEach(function (line) {
      var block = line.match(/^\u0001(\d+)\u0001$/);
      if (block) { closeList(); html.push(codeBlocks[Number(block[1])]); return; }
      var heading = line.match(/^(#{1,6})\s+(.*)$/);
      if (heading) {
        closeList();
        var level = heading[1].length;
        html.push('<h' + level + '>' + inline(heading[2]) + '</h' + level + '>');
        return;
      }
      if (/^\s*(-{3,}|\*{3,}|_{3,})\s*$/.test(line)) { closeList(); html.push('<hr>'); return; }
      var ul = line.match(/^\s*[-*+]\s+(.*)$/);
      var ol = line.match(/^\s*\d+[.)]\s+(.*)$/);
      if (ul || ol) {
        var tag = ul ? 'ul' : 'ol';
        if (inList !== tag) { closeList(); html.push('<' + tag + '>'); inList = tag; }
        html.push('<li>' + inline((ul || ol)[1]) + '</li>');
        return;
      }
      closeList();
      var quote = line.match(/^>\s?(.*)$/);
      if (quote) {
        if (!inQuote) { html.push('<blockquote>'); inQuote = true; }
        html.push('<p>' + inline(quote[1]) + '</p>');
        return;
      }
      if (inQuote) { html.push('</blockquote>'); inQuote = false; }
      if (line.trim() === '') return;
      html.push('<p>' + inline(line) + '</p>');
    });
    closeList();
    if (inQuote) html.push('</blockquote>');
    return html.join('\n');
  }

  function calcMarkdown() {
    var src = val('markdown-src');
    var preview = $('markdown-preview');
    var html = markdownToHtml(src);
    if (preview) preview.innerHTML = html;
    var words = src.trim() === '' ? 0 : src.trim().split(/\s+/).length;
    var result = rows([
      ['Characters', String(src.length)],
      ['Words', String(words)],
      ['Lines', String(src === '' ? 0 : src.split('\n').length)]
    ]);
    result.text = html;
    result.summary = 'Markdown preview (' + words + ' words)';
    return result;
  }

  function calcJson() {
    var src = val('json-src');
    need(src.trim() !== '');
    var parsed;
    try {
      parsed = JSON.parse(src);
    } catch (err) {
      var posMatch = /position (\d+)/.exec(err.message);
      var where = '';
      if (posMatch) {
        var pos = Number(posMatch[1]);
        var before = src.slice(0, pos);
        var line = before.split('\n').length;
        var col = pos - before.lastIndexOf('\n');
        where = ' — line ' + line + ', column ' + col;
      }
      throw new Error((STR.invalidJson || 'Invalid JSON') + ': ' + err.message + where);
    }
    var pretty = JSON.stringify(parsed, null, 2);
    var minified = JSON.stringify(parsed);
    function countNodes(node) {
      if (Array.isArray(node)) return 1 + node.reduce(function (a, n) { return a + countNodes(n); }, 0);
      if (node && typeof node === 'object') {
        return 1 + Object.keys(node).reduce(function (a, k) { return a + countNodes(node[k]); }, 0);
      }
      return 1;
    }
    var out = $('json-out');
    if (out) out.value = pretty;
    var result = rows([
      ['Status', STR.valid || 'Valid ✓'],
      ['Type', Array.isArray(parsed) ? 'array[' + parsed.length + ']'
        : parsed === null ? 'null' : typeof parsed],
      ['Nodes', String(countNodes(parsed))],
      ['Pretty size', pretty.length + ' chars'],
      ['Minified size', minified.length + ' chars']
    ]);
    result.text = pretty;
    result.summary = 'JSON valid (' + countNodes(parsed) + ' nodes)';
    return result;
  }

  function calcRegex() {
    var pattern = val('regex-pattern');
    var flags = val('regex-flags').replace(/[^gimsuy]/g, '');
    var text = val('regex-text');
    need(pattern !== '');
    if (flags.indexOf('g') === -1) flags += 'g';
    var re;
    try { re = new RegExp(pattern, flags); }
    catch (err) { throw new Error('Regex error: ' + err.message); }
    var matches = [], match, guard = 0;
    while ((match = re.exec(text)) !== null && guard++ < 500) {
      matches.push(match);
      if (match[0] === '') re.lastIndex++;               // avoid infinite loop
    }
    var highlighted = '', cursor = 0;
    matches.forEach(function (m) {
      highlighted += esc(text.slice(cursor, m.index)) +
        '<mark>' + esc(m[0] === '' ? '∅' : m[0]) + '</mark>';
      cursor = m.index + m[0].length;
    });
    highlighted += esc(text.slice(cursor));
    var pairs = [[(STR.matches || 'Matches'), String(matches.length)]];
    matches.slice(0, 20).forEach(function (m, idx) {
      var groups = m.slice(1).map(function (g, gi) {
        return '$' + (gi + 1) + '=' + (g === undefined ? '∅' : g);
      }).join(', ');
      pairs.push(['#' + (idx + 1) + ' @' + m.index,
        JSON.stringify(m[0]) + (groups ? '  (' + groups + ')' : '')]);
    });
    var result = rows(pairs);
    result.html = '<div class="regex-highlight" dir="ltr">' +
      (highlighted || esc(text)) + '</div>' + result.html;
    result.summary = 'Regex /' + pattern.slice(0, 40) + '/ → ' + matches.length + ' matches';
    return result;
  }

  function calcEncode() {
    var mode = val('encode-mode') || 'base64';
    var direction = val('encode-dir') || 'encode';
    var text = val('encode-text');
    need(text !== '');
    var out;
    try {
      if (mode === 'base64') {
        out = direction === 'encode'
          ? btoa(String.fromCharCode.apply(null, utf8Bytes(text)))
          : new TextDecoder().decode(
              Uint8Array.from(atob(text.replace(/\s+/g, '')), function (c) { return c.charCodeAt(0); }));
      } else {
        out = direction === 'encode' ? encodeURIComponent(text) : decodeURIComponent(text);
      }
    } catch (err) {
      throw new Error((direction === 'encode' ? 'Encode' : 'Decode') + ' failed: ' + err.message);
    }
    var field = $('encode-out');
    if (field) field.value = out;
    var result = rows([
      ['Mode', mode + ' · ' + direction],
      ['Input', text.length + ' chars'],
      ['Output', out.length + ' chars']
    ]);
    result.text = out;
    result.summary = mode + ' ' + direction + ' (' + text.length + ' → ' + out.length + ' chars)';
    return result;
  }

  function calcTimestamp() {
    var ts = num('timestamp-ts');
    var local = val('timestamp-dt');
    var date;
    if (ts !== null) {
      date = new Date(ts * 1000);
      need(!isNaN(date.getTime()));
    } else if (local) {
      date = new Date(local);
      need(!isNaN(date.getTime()));
      ts = Math.floor(date.getTime() / 1000);
    } else {
      throw new Error(STR.invalid || 'Enter a timestamp or a date.');
    }
    var nowSec = Math.floor(Date.now() / 1000);
    var diff = ts - nowSec;
    var rel = Math.abs(diff) < 60 ? Math.abs(diff) + ' s'
      : Math.abs(diff) < 3600 ? fmt(Math.abs(diff) / 60, 4) + ' min'
      : Math.abs(diff) < 86400 ? fmt(Math.abs(diff) / 3600, 4) + ' h'
      : fmt(Math.abs(diff) / 86400, 5) + ' days';
    return rows([
      ['Unix (s)', String(ts)],
      ['Unix (ms)', String(ts * 1000)],
      ['ISO 8601 UTC', date.toISOString()],
      ['Local', date.toLocaleString()],
      ['UTC', date.toUTCString()],
      ['Relative', diff === 0 ? 'now' : rel + (diff > 0 ? ' from now' : ' ago')]
    ]);
  }

  function uuidV4() {
    if (crypto.randomUUID) return crypto.randomUUID();
    var bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    var hex = Array.from(bytes, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) +
           '-' + hex.slice(16, 20) + '-' + hex.slice(20);
  }

  function calcUuidHash() {
    var text = val('uuidhash-text');
    var algo = val('uuidhash-algo') || 'SHA-256';
    var uuid = uuidV4();
    var pairs = [['UUID v4', uuid]];
    var finish = function (extraPairs, hashHex) {
      var result = rows(pairs.concat(extraPairs));
      result.text = hashHex || uuid;
      result.summary = 'UUID generated' + (hashHex ? ' + ' + algo + ' hash' : '');
      return result;
    };
    if (text === '' || !crypto.subtle) return finish([], null);
    return crypto.subtle.digest(algo, new TextEncoder().encode(text)).then(function (buf) {
      var hex = Array.from(new Uint8Array(buf), function (b) {
        return b.toString(16).padStart(2, '0');
      }).join('');
      return finish([[algo, hex], ['Digest size', (buf.byteLength * 8) + ' bits']], hex);
    });
  }

  /* ---------------- wiring ---------------- */

  var CALCULATORS = {
    ohm: calcOhm, divider: calcDivider, led: calcLed, resistor: calcResistor,
    wire: calcWire, battery: calcBattery, torque: calcTorque, gear: calcGear,
    belt: calcBelt, beam: calcBeam, spring: calcSpring, units: calcUnits,
    pid: calcPid, subnet: calcSubnet, aspect: calcAspect, palette: calcPalette,
    qr: calcQr, password: calcPassword, markdown: calcMarkdown, json: calcJson,
    regex: calcRegex, encode: calcEncode, timestamp: calcTimestamp,
    uuidhash: calcUuidHash
  };

  function runTool(toolId) {
    var out = $('out-' + toolId);
    if (!out || !CALCULATORS[toolId]) return;
    var done = function (result) {
      out.innerHTML = result.html;
      out.classList.remove('tool-error');
      lastText[toolId] = result.text;
      lastSummary[toolId] = (result.summary || result.text || '').slice(0, 480);
    };
    try {
      var result = CALCULATORS[toolId]();
      if (result && typeof result.then === 'function') {
        result.then(done, function (err) { showError(out, err); });
      } else {
        done(result);
      }
    } catch (err) {
      showError(out, err);
    }
  }

  function showError(out, err) {
    out.innerHTML = '<p class="tool-error-msg">' + esc(err.message || String(err)) + '</p>';
    out.classList.add('tool-error');
  }

  function copyText(text, button) {
    function feedback() {
      if (!button) return;
      var original = button.textContent;
      button.textContent = STR.copied || 'Copied ✓';
      setTimeout(function () { button.textContent = original; }, 1400);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(feedback, function () { fallbackCopy(text); feedback(); });
    } else {
      fallbackCopy(text);
      feedback();
    }
  }

  function fallbackCopy(text) {
    var area = document.createElement('textarea');
    area.value = text;
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    try { document.execCommand('copy'); } catch (err) { /* clipboard unavailable */ }
    document.body.removeChild(area);
  }

  function saveHistory(toolId, button) {
    var summary = lastSummary[toolId];
    if (!summary) { runTool(toolId); summary = lastSummary[toolId]; }
    if (!summary || !CFG.saveUrl) return;
    var body = new URLSearchParams();
    body.set('csrf', CFG.csrf || '');
    body.set('action', 'save_history');
    body.set('tool_id', toolId);
    body.set('summary', summary);
    button.disabled = true;
    fetch(CFG.saveUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString(),
      credentials: 'same-origin'
    }).then(function (res) { return res.json(); })
      .then(function (data) {
        button.textContent = data && data.ok ? (STR.saved || 'Saved ✓')
                                             : (STR.saveFailed || 'Could not save');
      })
      .catch(function () { button.textContent = STR.saveFailed || 'Could not save'; })
      .finally(function () {
        setTimeout(function () {
          button.disabled = false;
          button.textContent = STR.save || 'Save to history';
        }, 1800);
      });
  }

  function init() {
    // Search + category filter
    var search = $('tool-search');
    var chips = document.querySelectorAll('.filter-chip');
    var activeCat = 'all';
    function applyFilter() {
      var query = (search ? search.value : '').trim().toLowerCase();
      document.querySelectorAll('.tool-card').forEach(function (card) {
        var matchesCat = activeCat === 'all' || card.getAttribute('data-cat') === activeCat;
        var matchesText = query === '' ||
          (card.getAttribute('data-search') || '').toLowerCase().indexOf(query) !== -1;
        card.style.display = matchesCat && matchesText ? '' : 'none';
        var section = $('tool-' + card.getAttribute('data-tool'));
        if (section) section.style.display = matchesCat && matchesText ? '' : 'none';
      });
    }
    if (search) search.addEventListener('input', applyFilter);
    chips.forEach(function (chip) {
      chip.addEventListener('click', function () {
        chips.forEach(function (c) { c.classList.remove('active'); });
        chip.classList.add('active');
        activeCat = chip.getAttribute('data-cat') || 'all';
        applyFilter();
      });
    });

    // Buttons: calculate / copy / save per tool
    document.querySelectorAll('[data-action]').forEach(function (button) {
      button.addEventListener('click', function () {
        var toolId = button.getAttribute('data-tool');
        var action = button.getAttribute('data-action');
        if (action === 'calc') runTool(toolId);
        else if (action === 'copy') {
          if (!lastText[toolId]) runTool(toolId);
          if (lastText[toolId]) copyText(lastText[toolId], button);
        } else if (action === 'save') saveHistory(toolId, button);
      });
    });

    // Live recalculation on input (debounced per tool)
    var timers = {};
    document.querySelectorAll('.tool').forEach(function (section) {
      var toolId = section.getAttribute('data-tool');
      section.addEventListener('input', function () {
        clearTimeout(timers[toolId]);
        timers[toolId] = setTimeout(function () { runTool(toolId); }, 180);
      });
      section.addEventListener('change', function () { runTool(toolId); });
    });

    // Resistor band selects
    var colourNames = Object.keys(COLOURS);
    for (var k = 1; k <= 6; k++) {
      var sel = $('resistor-band' + k);
      if (sel && sel.options.length === 0) {
        sel.innerHTML = colourNames.map(function (name) {
          return '<option value="' + name + '">' + name + '</option>';
        }).join('');
      }
    }
    var defaults = ['yellow', 'violet', 'red', 'gold', 'brown', 'red'];
    defaults.forEach(function (name, idx) {
      var el = $('resistor-band' + (idx + 1));
      if (el) el.value = name;
    });
    var bandsSel = $('resistor-bands');
    if (bandsSel) bandsSel.addEventListener('change', paintResistor);

    // Units category switch
    fillUnitSelects();
    var catSel = $('units-cat');
    if (catSel) catSel.addEventListener('change', function () {
      fillUnitSelects();
      runTool('units');
    });
    var swap = $('units-swap');
    if (swap) swap.addEventListener('click', function () {
      var from = $('units-from'), to = $('units-to');
      var tmp = from.value; from.value = to.value; to.value = tmp;
      runTool('units');
    });

    // Wire table + palette swatch copy (event delegation)
    renderWireTable();
    document.addEventListener('click', function (event) {
      var swatch = event.target.closest ? event.target.closest('.swatch') : null;
      if (swatch) copyText(swatch.getAttribute('data-hex'), null);
    });

    // QR PNG download
    var download = $('qr-download');
    if (download) download.addEventListener('click', function () {
      var canvas = $('qr-canvas');
      if (!canvas) return;
      var link = document.createElement('a');
      link.download = 'mechavision-qr.png';
      link.href = canvas.toDataURL('image/png');
      link.click();
    });

    // JSON minify writes back into the output field
    var minify = $('json-minify');
    if (minify) minify.addEventListener('click', function () {
      try {
        var parsed = JSON.parse(val('json-src'));
        var out = $('json-out');
        if (out) out.value = JSON.stringify(parsed);
        lastText.json = JSON.stringify(parsed);
      } catch (err) {
        runTool('json');                                // shows the error with position
      }
    });

    // Timestamp "now"
    var nowBtn = $('timestamp-now');
    if (nowBtn) nowBtn.addEventListener('click', function () {
      var input = $('timestamp-ts');
      if (input) input.value = Math.floor(Date.now() / 1000);
      runTool('timestamp');
    });

    // Initial results for tools with sensible defaults
    ['ohm', 'divider', 'led', 'resistor', 'torque', 'gear', 'belt', 'units',
     'pid', 'beam', 'spring', 'battery', 'wire', 'qr', 'palette', 'markdown',
     'json', 'regex', 'encode', 'timestamp', 'aspect', 'subnet'].forEach(runTool);
  }

  // Exposed for reuse/testing (e.g. node --check + headless QR verification).
  var api = { qrEncode: qrEncode, pidSimulate: pidSimulate, markdownToHtml: markdownToHtml };
  if (typeof window !== 'undefined') window.MV_TOOLS_API = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;

  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', init);
    } else {
      init();
    }
  }
})();
