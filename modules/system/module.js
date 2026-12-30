/* Mechavision System module — progressive enhancement only.
   Everything works without JS; this adds health auto-refresh, permission-matrix toggles, copy buttons and confirm dialogs. */
(function () {
  'use strict';
  /* Confirm before destructive submits: <form data-confirm="..."> */
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });
  /* Copy-to-clipboard buttons: <button data-copy-target="#id"> */
  document.querySelectorAll('[data-copy-target]').forEach(function (button) {
    button.addEventListener('click', function () {
      var target = document.querySelector(button.getAttribute('data-copy-target'));
      if (!target) return;
      var text = target.textContent.trim();
      var done = function () {
        var original = button.textContent;
        button.textContent = button.getAttribute('data-copied') || 'Copied';
        setTimeout(function () { button.textContent = original; }, 1600);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {});
      } else {
        var area = document.createElement('textarea');
        area.value = text;
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); done(); } catch (e) { /* noop */ }
        area.remove();
      }
    });
  });
  /* Permission matrix: column toggle, row toggle, dirty highlighting. */
  var matrix = document.querySelector('[data-matrix]');
  if (matrix) {
    var boxes = Array.prototype.slice.call(matrix.querySelectorAll('input[type="checkbox"][data-role]'));
    var initial = new Map();
    boxes.forEach(function (box) { initial.set(box, box.checked); });
    var dirtyNote = document.querySelector('[data-matrix-dirty]');
    function refreshDirty() {
      var dirty = 0;
      boxes.forEach(function (box) {
        var changed = box.checked !== initial.get(box);
        box.classList.toggle('sys-dirty', changed);
        if (changed) dirty++;
      });
      if (dirtyNote) {
        dirtyNote.hidden = dirty === 0;
        var count = dirtyNote.querySelector('[data-dirty-count]');
        if (count) count.textContent = String(dirty);
      }
    }
    boxes.forEach(function (box) { box.addEventListener('change', refreshDirty); });
    /* Header checkbox toggles a whole role column. */
    matrix.querySelectorAll('[data-toggle-role]').forEach(function (toggle) {
      toggle.addEventListener('change', function () {
        var role = toggle.getAttribute('data-toggle-role');
        boxes.forEach(function (box) {
          if (box.getAttribute('data-role') === role && !box.disabled) {
            box.checked = toggle.checked;
          }
        });
        refreshDirty();
      });
    });
    /* Row button toggles one permission across editable roles. */
    matrix.querySelectorAll('[data-toggle-row]').forEach(function (button) {
      button.addEventListener('click', function () {
        var perm = button.getAttribute('data-toggle-row');
        var rowBoxes = boxes.filter(function (box) {
          return box.getAttribute('data-perm') === perm && !box.disabled;
        });
        var target = !rowBoxes.every(function (box) { return box.checked; });
        rowBoxes.forEach(function (box) { box.checked = target; });
        refreshDirty();
      });
    });
    /* Warn before leaving with unsaved matrix changes. */
    var form = matrix.closest('form');
    var submitted = false;
    if (form) {
      form.addEventListener('submit', function () { submitted = true; });
    }
    window.addEventListener('beforeunload', function (event) {
      if (submitted) return;
      var dirty = boxes.some(function (box) { return box.checked !== initial.get(box); });
      if (dirty) {
        event.preventDefault();
        event.returnValue = '';
      }
    });
  }
  /* Health auto-refresh: polls api.php?resource=health every 30s and
     updates the status hero without reloading the page. */
  var healthHero = document.querySelector('[data-health-hero]');
  if (healthHero) {
    var statusEl = healthHero.querySelector('[data-health-status]');
    var checkedEl = healthHero.querySelector('[data-health-checked]');
    var dotEl = healthHero.querySelector('[data-health-dot]');
    var labels = {
      operational: healthHero.getAttribute('data-label-operational') || 'Operational', degraded: healthHero.getAttribute('data-label-degraded') || 'Degraded',
      down: healthHero.getAttribute('data-label-down') || 'Down'
    };
    var dotClass = { operational: 'sys-dot sys-dot-ok', degraded: 'sys-dot sys-dot-warn', down: 'sys-dot sys-dot-bad' };
    function refreshHealth() {
      if (document.hidden) return;
      fetch('api.php?resource=health', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (response) { return response.ok ? response.json() : null; })
        .then(function (data) {
          if (!data || !data.data || !data.data.status) return;
          var status = data.data.status;
          if (statusEl && labels[status]) statusEl.textContent = labels[status];
          if (dotEl && dotClass[status]) dotEl.className = dotClass[status];
          if (checkedEl && data.data.checked_at) checkedEl.textContent = data.data.checked_at;
          healthHero.setAttribute('data-health-state', status);
        })
        .catch(function () { /* keep last known status */ });
    }
    setInterval(refreshHealth, 30000);
    var refreshButton = document.querySelector('[data-health-refresh]');
    if (refreshButton) {
      refreshButton.addEventListener('click', function (event) {
        event.preventDefault();
        refreshHealth();
      });
    }
  }
  /* Live table filter: <input data-filter-table="#id"> */
  document.querySelectorAll('[data-filter-table]').forEach(function (input) {
    var table = document.querySelector(input.getAttribute('data-filter-table'));
    if (!table) return;
    input.addEventListener('input', function () {
      var query = input.value.trim().toLowerCase();
      table.querySelectorAll('tbody tr').forEach(function (row) {
        row.style.display = row.textContent.toLowerCase().indexOf(query) === -1 ? 'none' : '';
      });
    });
  });
  /* Flag rollout slider mirrors its number input. */
  document.querySelectorAll('[data-rollout-range]').forEach(function (range) {
    var number = document.querySelector(range.getAttribute('data-rollout-range'));
    if (!number) return;
    range.addEventListener('input', function () { number.value = range.value; });
    number.addEventListener('input', function () { range.value = number.value; });
  });
})();
