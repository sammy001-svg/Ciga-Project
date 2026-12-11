/* ==========================================================================
   CIGA Africa Marketplace — front-end behaviour
   Sticky header, mobile drawer, account menu, quantity steppers, gallery,
   tab panels, add-to-cart without a page reload.
   ========================================================================== */
(function () {
  'use strict';

  var $  = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

  /* ------------------------------------------------------- sticky header */

  var header = $('#siteHeader');
  if (header) {
    var top = header.offsetTop + header.offsetHeight + 120;
    var spacer = null;

    window.addEventListener('scroll', function () {
      if (window.scrollY > top) {
        if (!header.classList.contains('is-stuck')) {
          spacer = document.createElement('div');
          spacer.style.height = header.offsetHeight + 'px';
          header.parentNode.insertBefore(spacer, header);
          header.classList.add('is-stuck');
        }
      } else if (header.classList.contains('is-stuck')) {
        header.classList.remove('is-stuck');
        if (spacer) { spacer.remove(); spacer = null; }
      }
    }, { passive: true });
  }

  /* -------------------------------------------------------- mobile drawer */

  var drawer  = $('#mobileNav');
  var backdrop = $('#navBackdrop');

  function openDrawer()  { drawer.classList.add('open'); backdrop.classList.add('open'); document.body.style.overflow = 'hidden'; }
  function closeDrawer() { drawer.classList.remove('open'); backdrop.classList.remove('open'); document.body.style.overflow = ''; }

  if (drawer && backdrop) {
    var toggle = $('#navToggle');
    if (toggle) toggle.addEventListener('click', openDrawer);
    var closeBtn = $('#navClose');
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    backdrop.addEventListener('click', closeDrawer);

    $$('.mobile-nav .sub-toggle').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var sub = btn.nextElementSibling;
        if (!sub) return;
        sub.classList.toggle('open');
        var icon = btn.querySelector('i');
        if (icon) icon.style.transform = sub.classList.contains('open') ? 'rotate(180deg)' : '';
      });
    });
  }

  /* --------------------------------------------------------- account menu */

  var um = $('#userMenu');
  if (um) {
    var umBtn = $('.user-menu-toggle', um);
    umBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      um.classList.toggle('open');
      umBtn.setAttribute('aria-expanded', um.classList.contains('open') ? 'true' : 'false');
    });
    document.addEventListener('click', function () {
      um.classList.remove('open');
      umBtn.setAttribute('aria-expanded', 'false');
    });
  }

  /* --------------------------------------------------------- back to top */

  var toTop = $('#toTop');
  if (toTop) {
    window.addEventListener('scroll', function () {
      toTop.classList.toggle('show', window.scrollY > 500);
    }, { passive: true });
    toTop.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }

  /* ------------------------------------------------------ dismiss alerts */

  document.addEventListener('click', function (e) {
    var x = e.target.closest('.alert-x');
    if (x) x.closest('.alert').remove();
  });

  // Fade flash messages out on their own.
  $$('.alert-success').forEach(function (a) {
    setTimeout(function () {
      a.style.transition = 'opacity .4s';
      a.style.opacity = '0';
      setTimeout(function () { a.remove(); }, 400);
    }, 6000);
  });

  /* ------------------------------------------------------ quantity steppers */

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.qty button');
    if (!btn) return;
    e.preventDefault();

    var box = btn.closest('.qty');
    var fld = box.querySelector('input');
    var min = parseInt(fld.getAttribute('min') || '1', 10);
    var max = parseInt(fld.getAttribute('max') || '0', 10);
    var now = parseInt(fld.value || min, 10) || min;

    now += btn.dataset.step === 'up' ? 1 : -1;
    if (now < min) now = min;
    if (max > 0 && now > max) now = max;

    fld.value = now;
    fld.dispatchEvent(new Event('change', { bubbles: true }));
  });

  // Cart rows: a quantity change submits its own little form.
  $$('.cart-qty input').forEach(function (fld) {
    fld.addEventListener('change', function () {
      var f = fld.closest('form');
      if (f) f.submit();
    });
  });

  /* ------------------------------------------------------ product gallery */

  var gMain = $('#galleryMain');
  if (gMain) {
    $$('.gallery-thumbs button').forEach(function (b) {
      b.addEventListener('click', function () {
        $$('.gallery-thumbs button').forEach(function (o) { o.classList.remove('active'); });
        b.classList.add('active');
        gMain.src = b.dataset.full;
        gMain.alt = b.dataset.alt || gMain.alt;
      });
    });
  }

  /* ---------------------------------------------------------- tab panels */

  $$('.panel-tabs').forEach(function (group) {
    $$('button', group).forEach(function (btn) {
      btn.addEventListener('click', function () {
        $$('button', group).forEach(function (b) { b.classList.remove('active'); });
        btn.classList.add('active');

        var scope = group.parentNode;
        $$('.panel', scope).forEach(function (p) { p.classList.remove('active'); });
        var target = $('#' + btn.dataset.panel, scope);
        if (target) target.classList.add('active');
      });
    });
  });

  /* Anything with data-go-panel opens that tab, wherever it sits on the page.
     Used by the "add your address" prompts on the account page. */
  document.addEventListener('click', function (e) {
    if (!e.target || !e.target.closest) return;        // text nodes, SVG, etc.
    var trigger = e.target.closest('[data-go-panel]');
    if (!trigger) return;

    var name = trigger.dataset.goPanel;
    var tab = $('.panel-tabs button[data-panel="' + name + '"]');
    if (!tab) return;

    e.preventDefault();
    tab.click();
    tab.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });

  /* ------------------------------------------------- payment option cards */

  /* A page can hold more than one of these groups - the subscribe page has a
     billing period and a payment method - so each one only ever clears its
     own radio group, never every card on the page. */

  $$('.pay-option').forEach(function (opt) {
    var radio = opt.querySelector('input[type=radio]');
    if (!radio) return;

    function sync() {
      var group = $$('.pay-option input[type=radio][name="' + radio.name + '"]');
      group.forEach(function (r) {
        var card = r.closest('.pay-option');
        if (card) card.classList.toggle('selected', r.checked);
      });
    }
    opt.addEventListener('click', function (e) {
      // Let a link or a real control inside the card do its own job.
      if (e.target.closest('a, button, input, textarea, select')) {
        if (e.target !== radio) return;
      }
      radio.checked = true;
      radio.dispatchEvent(new Event('change', { bubbles: true }));
    });
    radio.addEventListener('change', sync);
    if (radio.checked) opt.classList.add('selected');
  });

  /* ---------------------------------------------------- ajax add-to-cart */

  var base = (window.CIGA && window.CIGA.base) || '';

  document.addEventListener('submit', function (e) {
    var form = e.target.closest('form[data-ajax-cart]');
    if (!form) return;

    e.preventDefault();
    var btn = form.querySelector('button[type=submit]');
    var old = btn ? btn.innerHTML : '';
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Adding…'; }

    fetch(base + '/api/cart.php', { method: 'POST', body: new FormData(form) })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (btn) { btn.disabled = false; }

        var badge = $('#cartCount');
        if (badge && typeof d.count !== 'undefined') {
          badge.textContent = d.count;
          badge.classList.toggle('hide', d.count < 1);
        }

        if (d.ok) {
          if (btn) btn.innerHTML = '<i class="fa fa-check"></i> Added';
          toast(d.message || 'Added to your cart.', 'success');
          setTimeout(function () { if (btn) btn.innerHTML = old; }, 2200);
        } else {
          if (btn) btn.innerHTML = old;
          toast(d.message || 'That could not be added.', 'error');
        }
      })
      .catch(function () {
        if (btn) { btn.disabled = false; btn.innerHTML = old; }
        toast('Network problem — please try again.', 'error');
      });
  });

  /* ---------------------------------------------------------------- toast */

  function toast(message, type) {
    var host = $('#toastHost');
    if (!host) {
      host = document.createElement('div');
      host.id = 'toastHost';
      host.style.cssText = 'position:fixed;top:20px;right:20px;z-index:300;display:flex;' +
                           'flex-direction:column;gap:10px;max-width:340px';
      document.body.appendChild(host);
    }

    var el = document.createElement('div');
    el.className = 'alert alert-' + (type || 'success');
    el.style.cssText = 'box-shadow:0 10px 30px rgba(16,40,26,.18);margin:0;' +
                       'transition:all .3s;transform:translateX(20px);opacity:0;background:#fff';
    el.innerHTML = '<i class="fa fa-' + (type === 'error' ? 'exclamation-circle' : 'check-circle') +
                   '"></i><span>' + message + '</span>';
    host.appendChild(el);

    requestAnimationFrame(function () { el.style.transform = 'none'; el.style.opacity = '1'; });
    setTimeout(function () {
      el.style.transform = 'translateX(20px)';
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 320);
    }, 3800);
  }

  window.cigaToast = toast;

  /* ------------------------------------------- multi-image upload preview */

  $$('input[type=file][data-preview]').forEach(function (fld) {
    fld.addEventListener('change', function () {
      var host = $('#' + fld.dataset.preview);
      if (!host) return;
      host.innerHTML = '';

      Array.prototype.forEach.call(fld.files, function (file) {
        if (!file.type.startsWith('image/')) return;
        var img = document.createElement('img');
        img.style.cssText = 'width:84px;height:84px;object-fit:cover;border-radius:6px;' +
                            'border:1px solid #e4e9e4';
        img.src = URL.createObjectURL(file);
        img.onload = function () { URL.revokeObjectURL(img.src); };
        host.appendChild(img);
      });
    });
  });

  /* ------------------------------------------------- confirm destructive */

  document.addEventListener('submit', function (e) {
    var form = e.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) e.preventDefault();
  });

  document.addEventListener('click', function (e) {
    var link = e.target.closest('a[data-confirm]');
    if (link && !window.confirm(link.dataset.confirm)) e.preventDefault();
  });


  /* ----------------------------------------------- property carousels */
  /* The slides are a scroll-snapping strip, so swiping and keyboard
     scrolling already work with no script at all. This only adds the
     arrows, the dots, the counter and the thumbnail strip. */

  $$('[data-carousel]').forEach(function (car) {
    var track  = $('[data-carousel-track]', car);
    var slides = $$('[data-carousel-slide]', car);
    if (!track || slides.length < 2) return;

    var prev   = $('[data-carousel-prev]', car);
    var next   = $('[data-carousel-next]', car);
    var count  = $('[data-carousel-count]', car);
    var dots   = $$('[data-carousel-dot]', car);
    var thumbs = [];

    // The thumbnail strip sits outside the carousel, right after it.
    var strip = car.nextElementSibling;
    if (strip && strip.hasAttribute('data-carousel-thumbs')) {
      thumbs = $$('[data-carousel-dot]', strip);
    }

    var at = 0;

    function show(i, smooth) {
      at = Math.max(0, Math.min(i, slides.length - 1));
      track.scrollTo({
        left: slides[at].offsetLeft - track.offsetLeft,
        behavior: smooth === false ? 'auto' : 'smooth'
      });
      paint();
    }

    function paint() {
      if (count) count.textContent = (at + 1) + ' / ' + slides.length;
      dots.forEach(function (d, i) {
        d.classList.toggle('active', i === at);
        d.setAttribute('aria-selected', i === at ? 'true' : 'false');
      });
      thumbs.forEach(function (t, i) { t.classList.toggle('active', i === at); });
      if (prev) prev.disabled = false;
      if (next) next.disabled = false;
    }

    if (prev) prev.addEventListener('click', function () {
      show(at === 0 ? slides.length - 1 : at - 1);
    });
    if (next) next.addEventListener('click', function () {
      show(at === slides.length - 1 ? 0 : at + 1);
    });

    dots.concat(thumbs).forEach(function (btn) {
      btn.addEventListener('click', function () {
        show(parseInt(btn.getAttribute('data-carousel-dot'), 10) || 0);
      });
    });

    // Keep the dots honest when somebody swipes or scrolls the strip.
    var idle;
    track.addEventListener('scroll', function () {
      window.clearTimeout(idle);
      idle = window.setTimeout(function () {
        var mid = track.scrollLeft + track.clientWidth / 2;
        var best = 0;
        var gap = Infinity;
        slides.forEach(function (sl, i) {
          var c = sl.offsetLeft - track.offsetLeft + sl.clientWidth / 2;
          var d = Math.abs(c - mid);
          if (d < gap) { gap = d; best = i; }
        });
        at = best;
        paint();
      }, 90);
    });

    // Arrow keys, once the carousel has been focused or hovered.
    car.setAttribute('tabindex', '0');
    car.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft')  { e.preventDefault(); show(at === 0 ? slides.length - 1 : at - 1); }
      if (e.key === 'ArrowRight') { e.preventDefault(); show(at === slides.length - 1 ? 0 : at + 1); }
    });

    paint();
  });

  /* ---------------------------------------------- auto-submit filter form */

  $$('select[data-auto-submit]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var f = sel.closest('form');
      if (f) f.submit();
    });
  });

  /* ------------------------------------------ country -> county cascade */

  /* The county list arrives server-rendered, so this only has to handle the
     case where somebody changes the country. Each country calls its
     subdivisions something different, so the label moves with the list. */

  $$('select[data-country-select]').forEach(function (countrySel) {
    var form      = countrySel.closest('form') || document;
    var regionSel = form.querySelector('select[data-region-select]');
    var labelEl   = form.querySelector('[data-region-label]');
    if (!regionSel) return;

    var cache = {};

    function fill(data) {
      var label = data.label || 'Region';
      var star  = regionSel.hasAttribute('required') ? ' <span class="req">*</span>' : '';

      if (labelEl) labelEl.innerHTML = label + star;
      regionSel.setAttribute('data-label', label);

      regionSel.innerHTML = '';
      var first = document.createElement('option');
      first.value = '';
      first.textContent = data.regions.length
        ? 'Choose your ' + label.toLowerCase()
        : 'Not applicable';
      regionSel.appendChild(first);

      data.regions.forEach(function (r) {
        var o = document.createElement('option');
        o.value = r.code;
        o.textContent = r.name;
        regionSel.appendChild(o);
      });

      regionSel.disabled = false;
    }

    countrySel.addEventListener('change', function () {
      var code = countrySel.value;

      if (!code) {
        regionSel.innerHTML = '<option value="">Choose a country first</option>';
        regionSel.disabled  = true;
        return;
      }

      if (cache[code]) { fill(cache[code]); return; }

      regionSel.disabled  = true;
      regionSel.innerHTML = '<option value="">Loading…</option>';

      fetch(base + '/api/regions.php?country=' + encodeURIComponent(code))
        .then(function (r) { return r.json(); })
        .then(function (d) {
          cache[code] = d;
          fill(d);
        })
        .catch(function () {
          /* Offer the plain text box rather than a dead select. */
          regionSel.innerHTML = '<option value="">Could not load the list - please reload</option>';
          regionSel.disabled  = false;
        });
    });
  });

  /* ------------------------------------------- subscribe: the amount due */

  /* The package cards carry all three prices, so changing the billing period
     reprices the page without a round trip. The server still works out what
     is owed from the package and period it is sent - this is only the figure
     the seller reads before they pay. */

  var subForm = $('#subscribeForm');
  if (subForm) {
    var totalEl = subForm.querySelector('[data-total]');
    var noteEl  = subForm.querySelector('[data-total-note]');
    var units   = { monthly: 'month', quarterly: 'quarter', yearly: 'year' };
    var months  = { monthly: 1, quarterly: 3, yearly: 12 };

    function currency(n) {
      // Match the symbol the page is already printing.
      var sample = (totalEl && totalEl.getAttribute('data-symbol')) || '$';
      return sample + n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function repriceCards(period) {
      $$('[data-price-for]', subForm).forEach(function (el) {
        el.style.display = el.getAttribute('data-price-for') === period ? '' : 'none';
      });
    }

    function retotal() {
      var pkg    = subForm.querySelector('[data-plan-radio]:checked');
      var period = subForm.querySelector('[data-period-radio]:checked');
      if (!pkg || !period || !totalEl) return;

      var amount = parseFloat(pkg.getAttribute('data-' + period.value) || '0');
      repriceCards(period.value);

      if (!(amount > 0)) {
        totalEl.textContent = 'Talk to us';
        if (noteEl) {
          noteEl.textContent = 'That package is not sold for that period — pick another, '
                             + 'or get in touch and we will arrange it.';
        }
        return;
      }

      totalEl.textContent = currency(amount);
      if (noteEl) {
        var m = months[period.value] || 1;
        noteEl.textContent = 'for one ' + (units[period.value] || 'period')
          + (m > 1 ? ' — ' + currency(amount / m) + ' a month' : '');
      }
    }

    $$('[data-plan-radio], [data-period-radio]', subForm).forEach(function (r) {
      r.addEventListener('change', retotal);
    });
    retotal();
  }

  /* ----------------------------------------------------------- accordion */

  /* Open on arrival so the answers are readable with no script; the script
     closes all but the first and then lets them be toggled. */

  var faqs = $$('.faq-item');
  if (faqs.length) {
    faqs.forEach(function (item, i) {
      var q = item.querySelector('.faq-q');
      var a = item.querySelector('.faq-a');
      if (!q || !a) return;

      a.style.display = i === 0 ? 'block' : 'none';
      q.setAttribute('aria-expanded', i === 0 ? 'true' : 'false');

      q.addEventListener('click', function () {
        var open = q.getAttribute('aria-expanded') === 'true';
        faqs.forEach(function (other) {
          var oq = other.querySelector('.faq-q');
          var oa = other.querySelector('.faq-a');
          if (oq && oa) { oq.setAttribute('aria-expanded', 'false'); oa.style.display = 'none'; }
        });
        if (!open) { q.setAttribute('aria-expanded', 'true'); a.style.display = 'block'; }
      });
    });
  }

  /* -------------------------------------------- password visibility & match */

  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('.pw-toggle') : null;
    if (!btn) return;
    var wrap = btn.closest('.pw-wrap');
    var fld  = wrap ? wrap.querySelector('input') : null;
    if (!fld) return;

    var show = fld.type === 'password';
    fld.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');

    var icon = btn.querySelector('i');
    if (icon) {
      icon.classList.toggle('fa-eye', !show);
      icon.classList.toggle('fa-eye-slash', show);
    }
  });

  $$('input[data-match]').forEach(function (confirmFld) {
    var form   = confirmFld.form || document;
    var target = $(confirmFld.getAttribute('data-match'), form);
    if (!target) return;

    var note = $('[data-match-for="' + confirmFld.id + '"]', form);

    function syncMatch() {
      var a = target.value;
      var b = confirmFld.value;

      if (b === '') {
        confirmFld.setCustomValidity('');
        confirmFld.classList.remove('input-error');
        if (note) { note.textContent = ''; note.className = 'pw-match'; }
        return;
      }

      if (a === b) {
        confirmFld.setCustomValidity('');
        confirmFld.classList.remove('input-error');
        if (note) { note.textContent = 'Passwords match.'; note.className = 'pw-match ok'; }
      } else {
        confirmFld.setCustomValidity('Passwords do not match.');
        confirmFld.classList.add('input-error');
        if (note) { note.textContent = 'Passwords do not match.'; note.className = 'pw-match bad'; }
      }
    }

    target.addEventListener('input', syncMatch);
    confirmFld.addEventListener('input', syncMatch);
  });
})();
