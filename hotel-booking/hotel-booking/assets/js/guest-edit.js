(function () {
  var form = document.getElementById('editForm');
  if (!form) return;
  var $ = function (id) { return document.getElementById(id); };
  var peso = function (n) { return '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var oldTotal = parseFloat(form.dataset.oldtotal) || 0;
  var timer = null;

  function line(label, value, cls) {
    var d = document.createElement('div'); d.className = 'line ' + (cls || '');
    var a = document.createElement('span'); a.textContent = label;
    var b = document.createElement('span'); b.textContent = value;
    d.appendChild(a); d.appendChild(b); return d;
  }

  function params() {
    return new URLSearchParams({
      room_id: $('room_id').value, check_in: $('check_in').value, check_out: $('check_out').value,
      guests: $('guests').value || 0, extra_beds: $('extra_beds').value || 0, breakfast: $('breakfast').value || 0,
      exclude: form.dataset.booking
    });
  }

  function render(res) {
    var body = $('sumBody'), errs = $('sumErrors'), q = res.quote;
    body.textContent = ''; errs.textContent = '';
    if (q && q.nights > 0) {
      body.appendChild(line('Room ' + res.room.number + ' · ' + res.room.category, ''));
      body.appendChild(line(q.nights + ' night' + (q.nights > 1 ? 's' : ''), peso(q.room_charge)));
      if (q.extra_bed_charge > 0) body.appendChild(line('Extra beds', peso(q.extra_bed_charge)));
      if (q.breakfast_charge > 0) body.appendChild(line('Extra breakfast', peso(q.breakfast_charge)));
      if (q.tax_amount > 0) body.appendChild(line('Taxes and fees', peso(q.tax_amount)));
      body.appendChild(line('New total', peso(q.total), 'total'));
      body.appendChild(line('Current total', peso(oldTotal)));
      var diff = Math.round((q.total - oldTotal) * 100) / 100;
      if (diff !== 0) body.appendChild(line(diff > 0 ? 'You will pay more' : 'You will pay less', (diff > 0 ? '+' : '−') + peso(Math.abs(diff)), diff > 0 ? 'price-diff-up' : 'price-diff-down'));
    } else {
      body.textContent = 'Choose valid dates to see the new total.';
    }
    (res.errors || []).forEach(function (m) { var li = document.createElement('li'); li.textContent = m; errs.appendChild(li); });
    var note = $('availNote'), unavailable = (res.errors || []).some(function (m) { return /not available/.test(m); });
    note.className = 'mt-3 mb-0 small ' + (unavailable ? 'text-danger' : 'text-success');
    note.textContent = unavailable ? 'This room is not free for these dates.' : (res.ok ? 'This room is free for these dates.' : '');
    $('saveBtn').disabled = !res.ok;
  }

  function refreshQuote() {
    fetch(form.dataset.quote + '?' + params().toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).then(render)
      .catch(function () { $('sumBody').textContent = 'Could not load the price. Check your connection.'; });
  }

  // grey out rooms that are taken for the chosen dates (this booking's own dates never block it)
  function refreshRooms() {
    var ci = $('check_in').value, co = $('check_out').value;
    if (!ci || !co || co <= ci) return;
    var p = new URLSearchParams({ check_in: ci, check_out: co, exclude: form.dataset.booking });
    fetch(form.dataset.avail + '?' + p.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) return;
        res.rooms.forEach(function (r) {
          var opt = $('room_id').querySelector('option[value="' + r.room_id + '"]');
          if (!opt) return;
          opt.disabled = !r.available && !opt.selected;   // never disable the room that is currently chosen
          opt.textContent = opt.dataset.label + (r.available ? '' : ' — not free for these dates');
        });
      }).catch(function () {});
  }

  $('check_in').addEventListener('change', function () {
    var d = new Date($('check_in').value); if (isNaN(d)) return; d.setDate(d.getDate() + 1);
    var min = d.toISOString().slice(0, 10); $('check_out').min = min;
    if (!$('check_out').value || $('check_out').value < min) $('check_out').value = min;
  });
  ['check_in', 'check_out'].forEach(function (id) {
    $(id).addEventListener('change', function () { refreshRooms(); clearTimeout(timer); timer = setTimeout(refreshQuote, 100); });
  });
  ['room_id', 'guests', 'extra_beds', 'breakfast'].forEach(function (id) {
    $(id).addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(refreshQuote, 250); });
    $(id).addEventListener('change', function () { clearTimeout(timer); timer = setTimeout(refreshQuote, 100); });
  });
  refreshQuote();
})();
