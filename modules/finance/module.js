/* Mechavision Finance — converter, canvas charts, datatable, line editors.
   No dependencies. Data arrives via data-* attributes / JSON script tags. */
(function () {
  "use strict";

  var fmt = function (n, decimals) {
    var d = decimals === undefined ? 2 : decimals;
    return Number(n || 0).toLocaleString("en-US", {
      minimumFractionDigits: d, maximumFractionDigits: d
    });
  };
  var num = function (v) {
    var n = parseFloat(String(v || "").replace(/,/g, ""));
    return isNaN(n) ? 0 : n;
  };

  /* ---------------- Currency converter (live) ---------------- */
  function initConverter() {
    var root = document.querySelector("[data-fin-converter]");
    if (!root) return;
    var rates = {};
    try { rates = JSON.parse(root.getAttribute("data-rates") || "{}"); } catch (e) { rates = {}; }
    var amount = root.querySelector("[data-conv-amount]");
    var from = root.querySelector("[data-conv-from]");
    var to = root.querySelector("[data-conv-to]");
    var out = root.querySelector("[data-conv-result]");
    var rateLine = root.querySelector("[data-conv-rate]");
    var swap = root.querySelector("[data-conv-swap]");
    var copy = root.querySelector("[data-conv-copy]");
    if (!amount || !from || !to || !out) return;

    function decimalsFor(code) {
      var meta = rates[code] || {};
      return meta.decimals !== undefined ? meta.decimals : 2;
    }
    function convert() {
      var f = rates[from.value], t = rates[to.value];
      if (!f || !t || !f.rate || !t.rate) { out.textContent = "—"; return; }
      var cross = t.rate / f.rate;               // through USD, like lib.php
      var value = num(amount.value) * cross;
      var dec = decimalsFor(to.value);
      var factor = Math.pow(10, dec);
      value = Math.round(value * factor) / factor; // half-up for positives
      out.textContent = fmt(value, dec) + " " + to.value;
      if (rateLine) {
        rateLine.textContent = "1 " + from.value + " = " +
          fmt(cross, cross < 0.01 ? 6 : 4) + " " + to.value +
          "  ·  1 " + to.value + " = " + fmt(1 / cross, 1 / cross < 0.01 ? 6 : 4) +
          " " + from.value;
      }
      root.setAttribute("data-conv-value", String(value));
    }
    [amount, from, to].forEach(function (el) {
      el.addEventListener("input", convert);
      el.addEventListener("change", convert);
    });
    if (swap) swap.addEventListener("click", function () {
      var tmp = from.value; from.value = to.value; to.value = tmp; convert();
    });
    if (copy) copy.addEventListener("click", function () {
      var text = out.textContent;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text);
      }
      var old = copy.textContent;
      copy.textContent = copy.getAttribute("data-copied") || "✓";
      setTimeout(function () { copy.textContent = old; }, 1400);
    });
    convert();
  }

  /* ---------------- Canvas charts ---------------- */
  function setupCanvas(canvas) {
    var dpr = window.devicePixelRatio || 1;
    var rect = canvas.getBoundingClientRect();
    canvas.width = Math.max(300, rect.width) * dpr;
    canvas.height = Math.max(160, rect.height) * dpr;
    var ctx = canvas.getContext("2d");
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    return { ctx: ctx, w: Math.max(300, rect.width), h: Math.max(160, rect.height) };
  }

  function drawBars(canvas, data) {
    // data: {labels:[], series:[{name,color,values:[]}]}
    var s = setupCanvas(canvas), ctx = s.ctx;
    var padL = 8, padR = 8, padT = 26, padB = 30;
    var plotW = s.w - padL - padR, plotH = s.h - padT - padB;
    var max = 0;
    data.series.forEach(function (sr) {
      sr.values.forEach(function (v) { max = Math.max(max, Math.abs(v)); });
    });
    if (max === 0) max = 1;
    ctx.strokeStyle = "#2a2a31"; ctx.fillStyle = "#a7a7b3";
    ctx.font = "11px Tahoma, Arial"; ctx.textAlign = "center";
    for (var g = 0; g <= 4; g++) {
      var y = padT + plotH - (plotH * g / 4);
      ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(s.w - padR, y); ctx.stroke();
      ctx.fillText(fmt(max * g / 4, 0), padL + 22, y - 3);
    }
    var groups = data.labels.length || 1;
    var groupW = plotW / groups;
    var barW = Math.min(34, (groupW * 0.72) / data.series.length);
    data.labels.forEach(function (label, i) {
      var gx = padL + groupW * i + groupW / 2;
      data.series.forEach(function (sr, j) {
        var v = sr.values[i] || 0;
        var bh = Math.abs(v) / max * plotH;
        var x = gx - (barW * data.series.length) / 2 + j * barW;
        ctx.fillStyle = sr.color;
        ctx.fillRect(x, padT + plotH - bh, barW - 3, bh);
      });
      ctx.fillStyle = "#a7a7b3";
      ctx.fillText(String(label), gx, s.h - 10);
    });
    // Legend
    var lx = padL + 4;
    ctx.textAlign = "left";
    data.series.forEach(function (sr) {
      ctx.fillStyle = sr.color; ctx.fillRect(lx, 8, 12, 12);
      ctx.fillStyle = "#f2f2f4"; ctx.fillText(sr.name, lx + 16, 18);
      lx += 16 + ctx.measureText(sr.name).width + 22;
    });
  }

  function drawLine(canvas, data) {
    // data: {labels:[], values:[], color}
    var s = setupCanvas(canvas), ctx = s.ctx;
    var padL = 10, padR = 14, padT = 20, padB = 30;
    var plotW = s.w - padL - padR, plotH = s.h - padT - padB;
    var min = Math.min.apply(null, data.values.concat([0]));
    var max = Math.max.apply(null, data.values.concat([0]));
    if (max === min) max = min + 1;
    var xAt = function (i) {
      return padL + (data.values.length <= 1 ? plotW / 2
        : plotW * i / (data.values.length - 1));
    };
    var yAt = function (v) { return padT + plotH - (v - min) / (max - min) * plotH; };
    ctx.strokeStyle = "#2a2a31"; ctx.font = "11px Tahoma, Arial";
    ctx.fillStyle = "#a7a7b3"; ctx.textAlign = "center";
    [min, (min + max) / 2, max].forEach(function (v) {
      ctx.beginPath(); ctx.moveTo(padL, yAt(v)); ctx.lineTo(s.w - padR, yAt(v)); ctx.stroke();
      ctx.fillText(fmt(v, 0), padL + 24, yAt(v) - 3);
    });
    // Zero line in red when the forecast dips negative.
    if (min < 0) {
      ctx.strokeStyle = "#e11d2e"; ctx.setLineDash([5, 4]);
      ctx.beginPath(); ctx.moveTo(padL, yAt(0)); ctx.lineTo(s.w - padR, yAt(0)); ctx.stroke();
      ctx.setLineDash([]);
    }
    ctx.strokeStyle = data.color || "#e11d2e"; ctx.lineWidth = 2.5;
    ctx.beginPath();
    data.values.forEach(function (v, i) {
      if (i === 0) ctx.moveTo(xAt(i), yAt(v)); else ctx.lineTo(xAt(i), yAt(v));
    });
    ctx.stroke(); ctx.lineWidth = 1;
    data.values.forEach(function (v, i) {
      ctx.fillStyle = v < 0 ? "#ff5b6a" : "#fff";
      ctx.beginPath(); ctx.arc(xAt(i), yAt(v), 3.5, 0, Math.PI * 2); ctx.fill();
      ctx.fillStyle = "#a7a7b3";
      ctx.fillText(String(data.labels[i] || ""), xAt(i), s.h - 10);
    });
  }

  function initCharts() {
    document.querySelectorAll("canvas[data-fin-chart]").forEach(function (canvas) {
      var data;
      try { data = JSON.parse(canvas.getAttribute("data-fin-chart") || "{}"); }
      catch (e) { return; }
      var render = function () {
        if (data.type === "line") drawLine(canvas, data); else drawBars(canvas, data);
      };
      render();
      var t;
      window.addEventListener("resize", function () {
        clearTimeout(t); t = setTimeout(render, 160);
      });
    });
  }

  /* ---------------- Datatable: search + sort ---------------- */
  function initTables() {
    document.querySelectorAll("[data-fin-table]").forEach(function (wrap) {
      var table = wrap.querySelector("table");
      var search = wrap.querySelector("[data-fin-search]");
      if (!table) return;
      if (search) {
        search.addEventListener("input", function () {
          var q = search.value.trim().toLowerCase();
          table.querySelectorAll("tbody tr").forEach(function (row) {
            row.style.display =
              row.textContent.toLowerCase().indexOf(q) === -1 ? "none" : "";
          });
        });
      }
      table.querySelectorAll("thead th").forEach(function (th, idx) {
        th.style.cursor = "pointer";
        th.title = "Sort";
        th.addEventListener("click", function () {
          var dir = th.getAttribute("data-dir") === "asc" ? -1 : 1;
          th.setAttribute("data-dir", dir === 1 ? "asc" : "desc");
          var rows = Array.prototype.slice.call(
            table.querySelectorAll("tbody tr"));
          rows.sort(function (a, b) {
            var av = (a.children[idx] || {}).textContent || "";
            var bv = (b.children[idx] || {}).textContent || "";
            var an = parseFloat(av.replace(/[^0-9.\-]/g, ""));
            var bn = parseFloat(bv.replace(/[^0-9.\-]/g, ""));
            if (!isNaN(an) && !isNaN(bn) && av.match(/[0-9]/) && bv.match(/[0-9]/)) {
              return (an - bn) * dir;
            }
            return av.localeCompare(bv) * dir;
          });
          var tbody = table.querySelector("tbody");
          rows.forEach(function (r) { tbody.appendChild(r); });
        });
      });
    });
  }

  /* ---------------- Journal line editor + live balance ---------------- */
  function initJournalEditor() {
    var root = document.querySelector("[data-fin-journal]");
    if (!root) return;
    var linesBox = root.querySelector("[data-journal-lines]");
    var addBtn = root.querySelector("[data-journal-add]");
    var status = root.querySelector("[data-journal-status]");
    var template = root.querySelector("template[data-journal-template]");

    function recalc() {
      var debit = 0, credit = 0;
      root.querySelectorAll("[data-line-debit]").forEach(function (el) {
        debit += Math.round(num(el.value) * 100);
      });
      root.querySelectorAll("[data-line-credit]").forEach(function (el) {
        credit += Math.round(num(el.value) * 100);
      });
      var diff = debit - credit;
      if (status) {
        var okText = status.getAttribute("data-ok") || "Balanced";
        var badText = status.getAttribute("data-bad") || "Not balanced";
        status.textContent = (diff === 0 && debit > 0 ? "✓ " + okText : "✗ " + badText) +
          " · D " + fmt(debit / 100) + " / C " + fmt(credit / 100) +
          (diff !== 0 ? " · Δ " + fmt(diff / 100) : "");
        status.className = "fin-balance-live " +
          (diff === 0 && debit > 0 ? "ok" : "bad");
      }
      return diff === 0 && debit > 0;
    }
    root.addEventListener("input", recalc);
    if (addBtn && template && linesBox) {
      addBtn.addEventListener("click", function () {
        linesBox.appendChild(template.content.cloneNode(true));
        recalc();
      });
    }
    root.addEventListener("click", function (ev) {
      var btn = ev.target.closest("[data-line-remove]");
      if (!btn) return;
      var row = btn.closest(".fin-line-row");
      if (row && linesBox.children.length > 2) row.remove();
      recalc();
    });
    root.addEventListener("submit", function (ev) {
      if (!recalc()) {
        ev.preventDefault();
        if (status) status.scrollIntoView({ behavior: "smooth", block: "center" });
      }
    });
    recalc();
  }

  /* ---------------- Invoice item editor + live totals ---------------- */
  function initInvoiceEditor() {
    var root = document.querySelector("[data-fin-invoice]");
    if (!root) return;
    var itemsBox = root.querySelector("[data-invoice-items]");
    var addBtn = root.querySelector("[data-invoice-add]");
    var template = root.querySelector("template[data-invoice-template]");
    var out = root.querySelector("[data-invoice-totals]");

    function recalc() {
      var subtotal = 0;
      root.querySelectorAll(".fin-item-row").forEach(function (row) {
        var qty = num((row.querySelector("[data-item-qty]") || {}).value);
        var price = num((row.querySelector("[data-item-price]") || {}).value);
        var disc = num((row.querySelector("[data-item-disc]") || {}).value);
        subtotal += Math.round(qty * price * (1 - disc / 100) * 100);
      });
      var discPct = num((root.querySelector("[data-inv-discount]") || {}).value);
      var taxPct = num((root.querySelector("[data-inv-tax]") || {}).value);
      var discount = Math.round(subtotal * discPct / 100);
      var taxable = subtotal - discount;
      var tax = Math.round(taxable * taxPct / 100);
      if (out) {
        out.textContent =
          fmt(subtotal / 100) + " − " + fmt(discount / 100) +
          " + " + fmt(tax / 100) + " = " + fmt((taxable + tax) / 100);
      }
    }
    root.addEventListener("input", recalc);
    if (addBtn && template && itemsBox) {
      addBtn.addEventListener("click", function () {
        itemsBox.appendChild(template.content.cloneNode(true));
        recalc();
      });
    }
    root.addEventListener("click", function (ev) {
      var btn = ev.target.closest("[data-item-remove]");
      if (!btn) return;
      var row = btn.closest(".fin-item-row");
      if (row && itemsBox.children.length > 1) row.remove();
      recalc();
    });
    recalc();
  }

  /* ---------------- Confirm deletes ---------------- */
  function initConfirms() {
    document.querySelectorAll("form[data-confirm]").forEach(function (form) {
      form.addEventListener("submit", function (ev) {
        if (!window.confirm(form.getAttribute("data-confirm"))) ev.preventDefault();
      });
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    initConverter();
    initCharts();
    initTables();
    initJournalEditor();
    initInvoiceEditor();
    initConfirms();
  });
})();
