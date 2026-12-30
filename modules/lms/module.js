/* Mechavision LMS — quiz timer, progress bars, lesson nav, option picking.
   No framework, no external requests. Everything degrades without JS:
   forms still submit, progress still shows (server-rendered width). */
(function () {
  'use strict';

  /* ---------- progress bars: animate to data-percent ---------- */
  function initProgress() {
    document.querySelectorAll('.lms-progress > i[data-percent]').forEach(function (bar) {
      var pct = Math.max(0, Math.min(100, parseFloat(bar.dataset.percent) || 0));
      // Start from 0 so the transition is visible, then set the real width.
      bar.style.width = '0%';
      requestAnimationFrame(function () {
        requestAnimationFrame(function () { bar.style.width = pct + '%'; });
      });
      var wrap = bar.closest('.lms-progress');
      if (wrap) {
        wrap.setAttribute('role', 'progressbar');
        wrap.setAttribute('aria-valuemin', '0');
        wrap.setAttribute('aria-valuemax', '100');
        wrap.setAttribute('aria-valuenow', String(Math.round(pct)));
      }
    });
  }

  /* ---------- quiz timer: counts down, auto-submits at zero ---------- */
  function initQuizTimer() {
    var el = document.querySelector('[data-quiz-timer]');
    if (!el) return;
    var form = document.getElementById(el.dataset.quizTimer);
    var seconds = parseInt(el.dataset.seconds, 10) || 0;
    if (seconds <= 0) { el.hidden = true; return; }

    // Persist the deadline per quiz so a refresh does not reset the clock.
    var key = 'lms-quiz-deadline-' + (el.dataset.quizId || 'x');
    var deadline = parseInt(sessionStorage.getItem(key) || '0', 10);
    var now = Date.now();
    if (!deadline || deadline < now - 5000 || deadline > now + seconds * 1000 + 5000) {
      deadline = now + seconds * 1000;
      try { sessionStorage.setItem(key, String(deadline)); } catch (e) { /* private mode */ }
    }

    var submitted = false;
    function render(left) {
      var m = Math.floor(left / 60);
      var s = left % 60;
      el.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
      el.classList.toggle('low', left <= 60);
    }
    function tick() {
      var left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
      render(left);
      if (left <= 0 && !submitted) {
        submitted = true;
        try { sessionStorage.removeItem(key); } catch (e) { /* ignore */ }
        if (form) {
          form.dataset.timedOut = '1';
          if (typeof form.requestSubmit === 'function') form.requestSubmit();
          else form.submit();
        }
        return;
      }
      setTimeout(tick, 250);
    }
    tick();

    if (form) {
      form.addEventListener('submit', function () {
        try { sessionStorage.removeItem(key); } catch (e) { /* ignore */ }
      });
      // Warn before leaving an in-progress quiz.
      var dirty = false;
      form.addEventListener('change', function () { dirty = true; });
      window.addEventListener('beforeunload', function (ev) {
        if (dirty && !submitted && form.dataset.submitting !== '1') {
          ev.preventDefault();
          ev.returnValue = '';
        }
      });
      form.addEventListener('submit', function () { form.dataset.submitting = '1'; });
    }
  }

  /* ---------- option picking: highlight + answered counter ---------- */
  function initOptions() {
    var form = document.querySelector('form[data-quiz-form]');
    if (!form) return;
    var counter = document.querySelector('[data-answered-count]');
    var total = parseInt(form.dataset.quizForm, 10) || 0;

    function refresh() {
      form.querySelectorAll('.lms-option').forEach(function (label) {
        var input = label.querySelector('input');
        label.classList.toggle('picked', !!(input && input.checked));
      });
      if (counter && total > 0) {
        var answered = new Set();
        form.querySelectorAll('input:checked').forEach(function (input) {
          answered.add(input.name);
        });
        form.querySelectorAll('input[type=text][data-question]').forEach(function (input) {
          if (input.value.trim() !== '') answered.add(input.name);
        });
        counter.textContent = answered.size + ' / ' + total;
      }
    }
    form.addEventListener('change', refresh);
    form.addEventListener('input', refresh);
    refresh();

    // Confirm when submitting with unanswered questions (not on timeout).
    form.addEventListener('submit', function (ev) {
      if (form.dataset.timedOut === '1' || total === 0) return;
      var answered = new Set();
      form.querySelectorAll('input:checked').forEach(function (i) { answered.add(i.name); });
      form.querySelectorAll('input[type=text][data-question]').forEach(function (i) {
        if (i.value.trim() !== '') answered.add(i.name);
      });
      if (answered.size < total) {
        var msg = form.dataset.confirmIncomplete || 'Some questions are unanswered. Submit anyway?';
        if (!window.confirm(msg)) ev.preventDefault();
      }
    });
  }

  /* ---------- lesson keyboard nav: ← / → (RTL aware) ---------- */
  function initLessonNav() {
    var prev = document.querySelector('[data-lesson-prev]');
    var next = document.querySelector('[data-lesson-next]');
    if (!prev && !next) return;
    var rtl = document.documentElement.dir === 'rtl';
    document.addEventListener('keydown', function (ev) {
      var tag = (ev.target && ev.target.tagName) || '';
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || ev.target.isContentEditable) return;
      var goNext = rtl ? ev.key === 'ArrowLeft' : ev.key === 'ArrowRight';
      var goPrev = rtl ? ev.key === 'ArrowRight' : ev.key === 'ArrowLeft';
      if (goNext && next) window.location.href = next.href;
      if (goPrev && prev) window.location.href = prev.href;
    });
  }

  /* ---------- catalog live filter (progressive enhancement) ---------- */
  function initCatalogFilter() {
    var search = document.querySelector('[data-catalog-search]');
    var grid = document.querySelector('[data-catalog-grid]');
    if (!search || !grid) return;
    var cards = Array.prototype.slice.call(grid.children);
    var empty = document.querySelector('[data-catalog-empty]');
    search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      var visible = 0;
      cards.forEach(function (card) {
        var hit = q === '' || (card.dataset.search || '').toLowerCase().indexOf(q) !== -1;
        card.style.display = hit ? '' : 'none';
        if (hit) visible++;
      });
      if (empty) empty.hidden = visible !== 0;
    });
  }

  /* ---------- confirm destructive actions ---------- */
  function initConfirms() {
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (ev) {
        if (!window.confirm(form.dataset.confirm)) ev.preventDefault();
      });
    });
  }

  /* ---------- certificate code input: auto-uppercase, group dashes ---------- */
  function initCertInput() {
    var input = document.querySelector('[data-cert-code]');
    if (!input) return;
    input.addEventListener('input', function () {
      var v = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
      if (v.indexOf('MV') === 0) v = v.slice(2);
      var parts = [];
      for (var i = 0; i < v.length && parts.length < 4; i += 4) {
        parts.push(v.slice(i, i + 4));
      }
      // Last group is the single checksum character.
      var tail = '';
      if (parts.length === 4 && parts[3].length > 1) {
        tail = parts[3].slice(0, 1);
        parts[3] = parts[3].slice(0, 4);
      }
      input.value = v === '' ? '' : 'MV-' + parts.join('-') + (tail ? '-' + tail : '');
    });
  }

  /* ---------- copy verify code ---------- */
  function initCopy() {
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var text = btn.dataset.copy;
        var done = function () {
          var old = btn.textContent;
          btn.textContent = '✓';
          setTimeout(function () { btn.textContent = old; }, 1400);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done, function () { /* ignore */ });
        }
      });
    });
  }

  /* ---------- remember student email locally for convenience ---------- */
  function initEmailMemory() {
    var KEY = 'lms-student-email';
    document.querySelectorAll('input[data-remember-email]').forEach(function (input) {
      try {
        var saved = localStorage.getItem(KEY);
        if (saved && !input.value) input.value = saved;
      } catch (e) { /* ignore */ }
      input.addEventListener('change', function () {
        try { localStorage.setItem(KEY, input.value.trim().toLowerCase()); } catch (e) { /* ignore */ }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initProgress();
    initQuizTimer();
    initOptions();
    initLessonNav();
    initCatalogFilter();
    initConfirms();
    initCertInput();
    initCopy();
    initEmailMemory();
  });
})();
