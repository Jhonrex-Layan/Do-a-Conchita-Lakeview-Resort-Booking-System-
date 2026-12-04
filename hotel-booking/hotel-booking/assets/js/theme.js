(function () {
  // Light / dark switch. The choice is remembered in this browser; until the person chooses, the device setting is followed.
  var root = document.documentElement, KEY = 'dc-theme';
  function current() { return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light'; }
  function paint() {
    var dark = current() === 'dark';
    document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
      var i = b.querySelector('i'); if (i) i.className = dark ? 'bi bi-sun' : 'bi bi-moon-stars';
      var label = dark ? 'Switch to light mode' : 'Switch to dark mode';
      b.setAttribute('aria-label', label); b.title = label; b.setAttribute('aria-pressed', dark ? 'true' : 'false');
    });
    var m = document.querySelector('meta[name="theme-color"]');
    if (m) m.setAttribute('content', dark ? '#131412' : '#6a071c');
  }
  function apply(t, save) {
    root.setAttribute('data-theme', t); root.setAttribute('data-bs-theme', t);
    if (save) { try { localStorage.setItem(KEY, t); } catch (e) {} }
    paint();
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-theme-toggle]');
    if (b) apply(current() === 'dark' ? 'light' : 'dark', true);
  });
  try {
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
      var saved = null; try { saved = localStorage.getItem(KEY); } catch (x) {}
      if (!saved) apply(e.matches ? 'dark' : 'light', false);
    });
  } catch (e) {}
  paint();
})();
