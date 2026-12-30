/* Mechavision Community — progressive enhancement only.
   Everything works without JS; this adds poll-bar animation, character
   counters, leaderboard count-up, extra poll options and thread scroll. */
(function () {
  'use strict';
  function animatePollBars() {
    document.querySelectorAll('[data-poll-bar]').forEach(function (bar) {
      var target = bar.style.width || '0%';
      bar.style.width = '0%';
      // Force reflow so the transition actually runs.
      void bar.offsetWidth;
      requestAnimationFrame(function () {
        bar.style.width = target;
      });
    });
  }
  function initCounters() {
    document.querySelectorAll('[data-counter]').forEach(function (field) {
      var max = parseInt(field.getAttribute('maxlength') || '0', 10);
      if (!max) return;
      var label = field.closest('label');
      var out = label ? label.querySelector('[data-counter-out]') : null;
      if (!out) return;
      function update() {
        var left = max - field.value.length;
        out.textContent = String(left);
        out.style.color = left < 50 ? '#ff2b47' : '';
        out.style.fontWeight = left < 50 ? '800' : '';
      }
      field.addEventListener('input', update);
      update();
    });
  }
  function countUp(el) {
    var target = parseInt(el.getAttribute('data-count') || '0', 10);
    if (!target || target < 0) return;
    var duration = 900;
    var start = null;
    function step(ts) {
      if (start === null) start = ts;
      var progress = Math.min(1, (ts - start) / duration);
      var eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = String(Math.round(target * eased));
      if (progress < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }
  function initCountUps() {
    var items = document.querySelectorAll('[data-count]');
    if (!('IntersectionObserver' in window)) {
      items.forEach(countUp);
      return;
    }
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          countUp(entry.target);
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.4 });
    items.forEach(function (el) { observer.observe(el); });
  }
  function initLeaderboard() {
    document.querySelectorAll('[data-leaderboard]').forEach(function (board) {
      var rows = board.querySelectorAll('tbody tr, li');
      rows.forEach(function (row, index) {
        if (index < 3) row.classList.add('com-top-' + (index + 1));
      });
    });
  }
  function initPollForm() {
    var form = document.querySelector('[data-poll-form]');
    if (!form) return;
    var container = form.querySelector('[data-poll-options]');
    var button = form.querySelector('[data-add-option]');
    if (!container || !button) return;
    button.addEventListener('click', function () {
      var labels = container.querySelectorAll('label');
      if (labels.length >= 8) {
        button.disabled = true;
        return;
      }
      var label = document.createElement('label');
      var firstText = labels[0] ? labels[0].firstChild.textContent : 'Option';
      var base = firstText.replace(/\s*\d+\s*$/, '').trim();
      label.appendChild(document.createTextNode(base + ' ' + (labels.length + 1) + ' '));
      var input = document.createElement('input');
      input.type = 'text';
      input.name = 'options[]';
      input.maxLength = 190;
      label.appendChild(input);
      container.appendChild(label);
      input.focus();
      if (container.querySelectorAll('label').length >= 8) button.disabled = true;
    });
  }
  function initThread() {
    var thread = document.querySelector('[data-thread]');
    if (thread) thread.scrollTop = thread.scrollHeight;
  }
  function initConfirms() {
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (!window.confirm(form.getAttribute('data-confirm'))) {
          event.preventDefault();
        }
      });
    });
  }
  function initQuickSubmit() {
    document.querySelectorAll('.com-form textarea').forEach(function (area) {
      area.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
          var form = area.closest('form');
          if (form) form.requestSubmit();
        }
      });
    });
  }
  function init() {
    animatePollBars();
    initCounters();
    initCountUps();
    initLeaderboard();
    initPollForm();
    initThread();
    initConfirms();
    initQuickSubmit();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
