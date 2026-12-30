/* Mechavision Commerce — cart drawer, quantity pickers, filters, gallery,
   star rating input, toasts, confirm dialogs. No external libraries. */
(function () {
  'use strict';

  /* ------------------------------------------------------------- toast */
  var toastEl = null;
  var toastTimer = null;
  function toast(message) {
    if (!message) return;
    if (!toastEl) {
      toastEl = document.createElement('div');
      toastEl.id = 'shopToast';
      toastEl.setAttribute('role', 'status');
      document.body.appendChild(toastEl);
    }
    toastEl.textContent = message;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toastEl.classList.remove('show'); }, 3200);
  }
  window.shopToast = toast;

  // Flash message handed over from PHP via <body data-flash="...">
  var flash = document.body.getAttribute('data-flash');
  if (flash) setTimeout(function () { toast(flash); }, 250);

  /* -------------------------------------------------------- cart drawer */
  var drawer = document.querySelector('.cart-drawer');
  var backdrop = document.querySelector('.drawer-backdrop');
  function openDrawer() {
    if (!drawer) return;
    drawer.classList.add('open');
    if (backdrop) backdrop.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
  function closeDrawer() {
    if (!drawer) return;
    drawer.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
    document.body.style.overflow = '';
  }
  document.querySelectorAll('[data-open-cart]').forEach(function (btn) {
    btn.addEventListener('click', function (ev) { ev.preventDefault(); openDrawer(); });
  });
  document.querySelectorAll('[data-close-cart]').forEach(function (btn) {
    btn.addEventListener('click', closeDrawer);
  });
  if (backdrop) backdrop.addEventListener('click', closeDrawer);
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { closeDrawer(); closeLightbox(); }
  });
  if (document.body.getAttribute('data-open-cart') === '1') openDrawer();

  /* ----------------------------------------------------- quantity picker */
  document.querySelectorAll('.qty-picker').forEach(function (picker) {
    var input = picker.querySelector('input[type="number"]');
    if (!input) return;
    var min = parseInt(input.getAttribute('min') || '1', 10);
    var max = parseInt(input.getAttribute('max') || '99', 10);
    picker.querySelectorAll('button[data-step]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var next = (parseInt(input.value, 10) || min) + parseInt(btn.getAttribute('data-step'), 10);
        input.value = Math.max(min, Math.min(max, next));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
    input.addEventListener('change', function () {
      var v = parseInt(input.value, 10);
      if (isNaN(v)) v = min;
      input.value = Math.max(min, Math.min(max, v));
      // Cart page: live line-total preview before the form is submitted.
      var row = picker.closest('[data-line-price]');
      if (row) {
        var price = parseFloat(row.getAttribute('data-line-price')) || 0;
        var cell = row.querySelector('[data-line-total]');
        if (cell) cell.textContent = (price * input.value).toLocaleString('en-US');
      }
    });
  });

  /* ------------------------------------------------------------ filters */
  var filterForm = document.querySelector('form[data-filter-form]');
  if (filterForm) {
    var debounce = null;
    filterForm.querySelectorAll('select, input[type="checkbox"]').forEach(function (el) {
      el.addEventListener('change', function () { filterForm.submit(); });
    });
    var search = filterForm.querySelector('input[name="q"]');
    if (search) {
      search.addEventListener('input', function () {
        clearTimeout(debounce);
        debounce = setTimeout(function () {
          if (search.value.trim().length >= 2 || search.value.trim() === '') filterForm.submit();
        }, 700);
      });
    }
  }

  /* ------------------------------------------------------------- gallery */
  var mainImg = document.querySelector('.gallery-main img');
  document.querySelectorAll('.gallery-thumbs button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!mainImg) return;
      mainImg.src = btn.getAttribute('data-full') || btn.querySelector('img').src;
      document.querySelectorAll('.gallery-thumbs button').forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
    });
  });
  var lightbox = document.querySelector('.lightbox');
  function closeLightbox() { if (lightbox) lightbox.classList.remove('open'); }
  var galleryMain = document.querySelector('.gallery-main');
  if (galleryMain && lightbox) {
    galleryMain.addEventListener('click', function () {
      var img = galleryMain.querySelector('img');
      if (!img) return;
      lightbox.querySelector('img').src = img.src;
      lightbox.classList.add('open');
    });
    lightbox.addEventListener('click', closeLightbox);
  }

  /* --------------------------------------------------------- star input */
  document.querySelectorAll('.star-input').forEach(function (wrap) {
    var hidden = wrap.parentElement.querySelector('input[name="rating"]');
    var buttons = wrap.querySelectorAll('button');
    function paint(n) {
      buttons.forEach(function (b, i) { b.classList.toggle('on', i < n); });
    }
    buttons.forEach(function (btn, i) {
      btn.addEventListener('click', function () {
        if (hidden) hidden.value = String(i + 1);
        paint(i + 1);
      });
      btn.addEventListener('mouseenter', function () { paint(i + 1); });
    });
    wrap.addEventListener('mouseleave', function () {
      paint(hidden ? parseInt(hidden.value, 10) || 0 : 0);
    });
    paint(hidden ? parseInt(hidden.value, 10) || 0 : 0);
  });

  /* ------------------------------------------- confirm + submit feedback */
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });
  document.querySelectorAll('form[data-toast-submit]').forEach(function (form) {
    form.addEventListener('submit', function () {
      toast(form.getAttribute('data-toast-submit'));
      var btn = form.querySelector('button[type="submit"], button:not([type])');
      if (btn) { btn.disabled = true; setTimeout(function () { btn.disabled = false; }, 4000); }
    });
  });

  /* --------------------------------------------- checkout zone fee preview */
  var zoneSelect = document.querySelector('select[name="shipping_zone_id"]');
  if (zoneSelect) {
    var feeCell = document.querySelector('[data-shipping-preview]');
    var totalCell = document.querySelector('[data-total-preview]');
    var baseTotal = totalCell ? parseFloat(totalCell.getAttribute('data-base-total')) || 0 : 0;
    var currency = feeCell ? feeCell.getAttribute('data-currency') || '' : '';
    function paintZone() {
      var opt = zoneSelect.options[zoneSelect.selectedIndex];
      if (!opt || !feeCell) return;
      var fee = parseFloat(opt.getAttribute('data-fee')) || 0;
      var freeOver = parseFloat(opt.getAttribute('data-free-over')) || 0;
      var afterDiscount = parseFloat(feeCell.getAttribute('data-after-discount')) || 0;
      if (freeOver > 0 && afterDiscount >= freeOver) fee = 0;
      feeCell.textContent = fee === 0 ? feeCell.getAttribute('data-free-label') || '0'
        : fee.toLocaleString('en-US') + ' ' + currency;
      if (totalCell) {
        totalCell.textContent = (baseTotal + fee).toLocaleString('en-US') + ' ' + currency;
      }
    }
    zoneSelect.addEventListener('change', paintZone);
    paintZone();
  }

  /* ------------------------------------------------- copy order number */
  document.querySelectorAll('[data-copy]').forEach(function (el) {
    el.addEventListener('click', function () {
      var text = el.getAttribute('data-copy');
      if (navigator.clipboard && text) {
        navigator.clipboard.writeText(text).then(function () { toast(text); });
      }
    });
  });

  /* ---------------------------------------------- reveal on scroll (soft) */
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.08 });
    document.querySelectorAll('.product-card, .panel').forEach(function (el) {
      el.classList.add('reveal');
      io.observe(el);
    });
  }
})();
