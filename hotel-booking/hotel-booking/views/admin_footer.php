  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script>
(function () {
  var t = document.getElementById('sideToggle'), s = document.getElementById('adminSide'), bd = document.getElementById('sideBackdrop');
  function setOpen(open) {
    s.classList.toggle('open', open); if (bd) bd.classList.toggle('show', open);
    if (t) t.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  if (t) t.addEventListener('click', function () { setOpen(!s.classList.contains('open')); });
  if (bd) bd.addEventListener('click', function () { setOpen(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
  // press "/" anywhere to jump to the search box
  document.addEventListener('keydown', function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    if (e.key === '/' && tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
      var q = document.querySelector('.admin-search input'); if (q) { e.preventDefault(); q.focus(); }
    }
  });
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
  });
})();
</script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= e($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
