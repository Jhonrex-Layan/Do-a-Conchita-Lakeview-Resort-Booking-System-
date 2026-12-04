(function () {
  // Click a room picture to see it zoomed in. Click anywhere, press Esc or use the close button to return.
  var targets = document.querySelectorAll('.room-card .photo, img.book-photo');
  if (!targets.length) return;

  var box = document.createElement('div');
  box.className = 'zoom-overlay';
  box.setAttribute('role', 'dialog');
  box.setAttribute('aria-modal', 'true');
  box.setAttribute('aria-label', 'Room picture');
  box.hidden = true;
  box.innerHTML = '<button type="button" class="zoom-close" aria-label="Close picture">&times;</button>' +
                  '<figure class="zoom-fig"><div class="zoom-frame"><img alt="">' +
                  '<div class="zoom-actions"><a class="btn btn-oxblood btn-lg zoom-book" hidden><i class="bi bi-calendar-plus"></i> <span>Book now</span></a>' +
                  '<span class="zoom-note" hidden></span></div></div><figcaption></figcaption></figure>';
  document.body.appendChild(box);
  var big = box.querySelector('img'), cap = box.querySelector('figcaption'), closeBtn = box.querySelector('.zoom-close');
  var bookBtn = box.querySelector('.zoom-book'), note = box.querySelector('.zoom-note');
  var opener = null;

  function open(el) {
    var img = el.tagName === 'IMG' ? el : el.querySelector('img');
    if (!img) return;
    var card = el.closest ? el.closest('.room-card') : null;
    var title = card && card.querySelector('h3') ? card.querySelector('h3').textContent.trim() : '';
    var no = card && card.querySelector('.roomno') ? card.querySelector('.roomno').textContent.trim() : '';
    big.src = img.currentSrc || img.src;
    big.alt = img.alt || '';
    box.classList.remove('magnified');
    cap.textContent = [title, no].filter(Boolean).join(' · ') || img.alt || '';
    // Book button: reuse the room card's own link so the dates, room and sign-in rule stay exactly the same.
    var link = card ? card.querySelector('a.btn[href*="book.php"]') : null;
    var blocked = card ? card.querySelector('button[disabled]') : null;
    bookBtn.hidden = true; note.hidden = true;
    if (link) {
      bookBtn.href = link.href;
      bookBtn.querySelector('span').textContent = /sign in/i.test(link.textContent) ? 'Sign in to book' : 'Book now';
      bookBtn.hidden = false;
    } else if (blocked) {
      note.textContent = blocked.textContent.trim();
      note.hidden = false;
    }
    opener = el;
    box.hidden = false;
    document.body.classList.add('zoom-open');
    requestAnimationFrame(function () { box.classList.add('show'); });
    closeBtn.focus();
  }
  function close() {
    if (box.hidden) return;
    box.classList.remove('show', 'magnified');
    box.hidden = true;
    document.body.classList.remove('zoom-open');
    big.removeAttribute('src');
    if (opener && opener.focus) opener.focus();
  }

  targets.forEach(function (el) {
    el.classList.add('zoomable');
    el.setAttribute('tabindex', '0');
    el.setAttribute('role', 'button');
    el.setAttribute('aria-label', 'Zoom in on the room picture');
    el.addEventListener('click', function () { open(el); });
    el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(el); } });
  });
  // Click the picture to zoom in even more; click it again to fit the screen. Scroll or drag to look around.
  big.addEventListener('click', function (e) {
    e.stopPropagation();
    var on = box.classList.toggle('magnified');
    big.title = on ? 'Click to fit the screen' : 'Click to zoom in more';
    if (on) { box.scrollTop = (box.scrollHeight - box.clientHeight) / 2; box.scrollLeft = (box.scrollWidth - box.clientWidth) / 2; }
  });
  big.title = 'Click to zoom in more';
  // A click on the Book button must go through; a click anywhere else on the dark area closes the picture.
  bookBtn.addEventListener('click', function (e) { e.stopPropagation(); });
  box.addEventListener('click', function (e) { if (e.target.closest('.zoom-book')) return; close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
