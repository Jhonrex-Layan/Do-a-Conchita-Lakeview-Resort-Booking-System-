    </div>

    <?php if (!empty($authFooter)): ?><div class="ga-foot"><?= e($authFooter) ?></div><?php endif; ?>
  </section>

</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('[data-toggle-password]').forEach(function (b) {
  b.addEventListener('click', function () {
    var i = document.getElementById(b.dataset.togglePassword); if (!i) return;
    var show = i.type === 'password'; i.type = show ? 'text' : 'password';
    b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    b.firstElementChild.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
  });
});
</script>
</body></html>
