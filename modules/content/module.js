/* Mechavision content module — editor counters, language tabs,
   popup triggers (delay/scroll/exit), banner dismiss, A/B assignment
   cookie + conversion beacon, comment reply focus, share copy.
   No dependencies, no external requests except same-origin beacons. */
(function () {
  'use strict';
  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  }
  function cookieGet(name) {
    var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : null;
  }
  function cookieSet(name, value, days) {
    var exp = '';
    if (days) {
      var d = new Date();
      d.setTime(d.getTime() + days * 86400000);
      exp = '; expires=' + d.toUTCString();
    }
    document.cookie = name + '=' + encodeURIComponent(value) + exp +
      '; path=/; SameSite=Lax';
  }
  /* ---------- Editor character / word counters ---------- */
  // Any field with data-counter shows "n chars · w words"; data-max
  // turns it red past the SEO-friendly limit. Works for ku/ar/en
  // because counting is by code points, not bytes.
  $$('[data-counter]').forEach(function (field) {
    var out = document.createElement('div');
    out.className = 'cnt-counter';
    field.parentNode.insertBefore(out, field.nextSibling);
    var max = parseInt(field.getAttribute('data-max') || '0', 10);
    var charsLabel = field.getAttribute('data-chars') || 'characters';
    var wordsLabel = field.getAttribute('data-words') || 'words';
    function update() {
      var text = field.value || '';
      var chars = Array.from(text).length;
      var plain = text.replace(/<[^>]*>/g, ' ').trim();
      var words = plain === '' ? 0 : plain.split(/\s+/).length;
      out.textContent = chars + ' ' + charsLabel +
        (max ? ' / ' + max : '') + ' · ' + words + ' ' + wordsLabel;
      out.classList.toggle('over', max > 0 && chars > max);
    }
    field.addEventListener('input', update);
    update();
  });
  /* ---------- Admin language tabs (ku / ar / en panes) ---------- */
  $$('.cnt-langtabs').forEach(function (tabs) {
    var form = tabs.closest('form') || document;
    $$('button[data-lang]', tabs).forEach(function (btn) {
      btn.addEventListener('click', function (ev) {
        ev.preventDefault();
        $$('button[data-lang]', tabs).forEach(function (b) {
          b.classList.toggle('on', b === btn);
        });
        $$('.cnt-langpane', form).forEach(function (pane) {
          pane.classList.toggle('on',
            pane.getAttribute('data-pane') === btn.getAttribute('data-lang'));
        });
      });
    });
  });
  /* ---------- Slug auto-fill from the English/Kurdish title ---------- */
  // Mirrors the server slugify loosely for Latin text; the server
  // re-slugifies ku/ar titles properly on save, so this is a preview.
  var slugField = $('[data-slug-target]');
  if (slugField) {
    var source = document.getElementById(slugField.getAttribute('data-slug-target'));
    if (source && !slugField.value) {
      source.addEventListener('input', function () {
        if (slugField.dataset.touched) { return; }
        slugField.value = source.value.toLowerCase().trim()
          .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
      });
      slugField.addEventListener('input', function () {
        slugField.dataset.touched = '1';
      });
    }
  }
  /* ---------- Confirm before destructive submits ---------- */
  $$('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        ev.preventDefault();
      }
    });
  });
  /* ---------- Popup: delay / scroll / exit-intent, frequency cap --- */
  var popup = $('[data-cnt-popup]');
  if (popup) {
    var id = popup.getAttribute('data-cnt-popup');
    var trigger = popup.getAttribute('data-trigger') || 'delay';
    var delay = parseInt(popup.getAttribute('data-delay') || '5', 10) * 1000;
    var scrollPct = parseInt(popup.getAttribute('data-scroll') || '50', 10);
    var freqDays = parseInt(popup.getAttribute('data-frequency') || '7', 10);
    var seenKey = 'cnt_popup_' + id;
    var lastSeen = parseInt(cookieGet(seenKey) || '0', 10);
    var capped = freqDays > 0 && lastSeen &&
      (Date.now() - lastSeen) < freqDays * 86400000;
    var shown = false;
    function show() {
      if (shown || capped) { return; }
      shown = true;
      popup.classList.add('show');
      cookieSet(seenKey, String(Date.now()), Math.max(freqDays, 1));
      beacon('popup_view', id);
    }
    function hide() { popup.classList.remove('show'); }
    if (!capped) {
      if (trigger === 'immediate') {
        show();
      } else if (trigger === 'scroll') {
        var onScroll = function () {
          var h = document.documentElement;
          var pct = (h.scrollTop + window.innerHeight) /
            Math.max(h.scrollHeight, 1) * 100;
          if (pct >= scrollPct) {
            window.removeEventListener('scroll', onScroll);
            show();
          }
        };
        window.addEventListener('scroll', onScroll, { passive: true });
      } else if (trigger === 'exit') {
        document.addEventListener('mouseleave', function (ev) {
          if (ev.clientY <= 0) { show(); }
        });
        // Touch devices have no exit intent: fall back to the delay.
        if ('ontouchstart' in window) { setTimeout(show, delay); }
      } else {
        setTimeout(show, delay);
      }
    }
    $$('[data-cnt-close]', popup).forEach(function (btn) {
      btn.addEventListener('click', hide);
    });
    popup.addEventListener('click', function (ev) {
      if (ev.target === popup) { hide(); }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') { hide(); }
    });
    var cta = $('[data-cnt-cta]', popup);
    if (cta) {
      cta.addEventListener('click', function () { beacon('popup_click', id); });
    }
  }
  /* ---------- Banner dismiss (remembered per banner) ---------- */
  $$('[data-cnt-banner]').forEach(function (banner) {
    var bid = banner.getAttribute('data-cnt-banner');
    if (cookieGet('cnt_banner_' + bid)) {
      banner.style.display = 'none';
      return;
    }
    var x = $('[data-cnt-close]', banner);
    if (x) {
      x.addEventListener('click', function () {
        banner.style.display = 'none';
        cookieSet('cnt_banner_' + bid, '1', 14);
      });
    }
    var link = $('[data-cnt-cta]', banner);
    if (link) {
      link.addEventListener('click', function () { beacon('banner_click', bid); });
    }
  });
  /* ---------- Same-origin beacon (popup/banner/social counters) ---- */
  function beacon(kind, id) {
    var url = 'index.php?beacon=' + encodeURIComponent(kind) +
      '&id=' + encodeURIComponent(id);
    if (navigator.sendBeacon) {
      navigator.sendBeacon(url);
    } else {
      var img = new Image();
      img.src = url;
    }
  }
  $$('[data-cnt-social]').forEach(function (link) {
    link.addEventListener('click', function () {
      beacon('social_click', link.getAttribute('data-cnt-social'));
    });
  });
  /* ---------- A/B assignment cookie + conversion ---------- */
  // Server picks the variant (sticky hash) and prints data attributes;
  // JS stores it in a cookie so repeat visits stay consistent even if
  // the visitor key changes, and fires the conversion beacon when a
  // [data-ab-convert] element is clicked.
  var abBox = $('[data-ab-test]');
  if (abBox) {
    var testKey = abBox.getAttribute('data-ab-test');
    var variantId = abBox.getAttribute('data-ab-variant');
    var existing = cookieGet('cnt_ab_' + testKey);
    if (!existing && variantId) {
      cookieSet('cnt_ab_' + testKey, variantId, 90);
    }
    $$('[data-ab-convert]').forEach(function (el) {
      el.addEventListener('click', function () {
        beacon('ab_convert', el.getAttribute('data-ab-convert') || variantId);
      });
    });
  }
  /* ---------- Comment reply: set parent + focus the form ---------- */
  $$('[data-reply-to]').forEach(function (btn) {
    btn.addEventListener('click', function (ev) {
      ev.preventDefault();
      var parent = $('#cnt-parent-id');
      var body = $('#cnt-comment-body');
      if (parent) { parent.value = btn.getAttribute('data-reply-to'); }
      if (body) {
        body.focus();
        body.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  });
  /* ---------- Share: native share sheet or copy link ---------- */
  $$('[data-share]').forEach(function (btn) {
    btn.addEventListener('click', function (ev) {
      ev.preventDefault();
      var url = btn.getAttribute('data-share') || window.location.href;
      if (navigator.share) {
        navigator.share({ title: document.title, url: url }).catch(function () {});
      } else if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function () {
          var old = btn.textContent;
          btn.textContent = '✓';
          setTimeout(function () { btn.textContent = old; }, 1600);
        });
      }
    });
  });
  /* ---------- Reading progress bar on articles ---------- */
  var article = $('.cnt-article');
  if (article) {
    var bar = document.createElement('div');
    bar.style.cssText = 'position:fixed;top:0;inset-inline-start:0;height:3px;' +
      'background:linear-gradient(90deg,#e8102e,#ff2b47);z-index:99;width:0';
    document.body.appendChild(bar);
    window.addEventListener('scroll', function () {
      var h = document.documentElement;
      var max = h.scrollHeight - window.innerHeight;
      bar.style.width = (max > 0 ? (h.scrollTop / max * 100) : 0) + '%';
    }, { passive: true });
  }
})();
