    </div><!-- /.dash-body -->

    <footer style="padding:18px 28px;border-top:1px solid var(--line);background:#fff;
                   font-size:.82rem;color:var(--muted);display:flex;gap:14px;
                   justify-content:space-between;flex-wrap:wrap">
      <span>&copy; <?= date('Y') ?> <?= e(setting('company_legal', SITE_NAME)) ?></span>
      <span>
        Need a hand? <a href="mailto:<?= e(setting('email', '')) ?>"><?= e(setting('email', '')) ?></a>
        &nbsp;·&nbsp; <?= e(setting('phone', '')) ?>
      </span>
    </footer>
  </div><!-- /.dash-main -->
</div><!-- /.dash-layout -->

<script src="<?= e(asset('js/site.js')) ?>?v=1.0"></script>
<script>
  window.CIGA = { base: <?= json_encode(base_url()) ?>, token: <?= json_encode(csrf_token()) ?> };

  /* Sidebar drawer on small screens. */
  (function () {
    var aside = document.getElementById('dashAside');
    var back  = document.getElementById('dashBackdrop');
    var burger = document.getElementById('dashBurger');
    if (!aside || !back || !burger) return;

    function open()  { aside.classList.add('open');    back.classList.add('open'); }
    function close() { aside.classList.remove('open'); back.classList.remove('open'); }

    burger.addEventListener('click', open);
    back.addEventListener('click', close);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') close();
    });
  })();
</script>
</body>
</html>
