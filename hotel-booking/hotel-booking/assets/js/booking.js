(function () {
  var form = document.getElementById('bookForm');
  if (!form) return;
  var $ = function (id) { return document.getElementById(id); };
  var peso = function (n) { return '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var capMin = +form.dataset.capmin, capMax = +form.dataset.capmax, freeBf = +form.dataset.free;
  var touchedBeds = false, touchedBf = false, timer = null, lastOk = false;

  // ---- ID preview (camera scan)
  function pickFile(input) {
    input.addEventListener('change', function () {
      var f = input.files && input.files[0];
      var img = $('idPreview'), nm = $('idName');
      if (!f) { img.style.display = 'none'; nm.textContent = 'No picture chosen yet.'; return; }
      var okType = /^image\/(jpeg|png)$/.test(f.type);
      if (!okType) { nm.textContent = 'That file is not a JPG or PNG picture.'; input.value = ''; img.style.display = 'none'; return; }
      if (f.size > 5 * 1024 * 1024) { nm.textContent = 'That picture is larger than 5 MB. Scan it again.'; input.value = ''; img.style.display = 'none'; return; }
      nm.textContent = f.name + ' (' + Math.round(f.size / 1024) + ' KB)';
      var rd = new FileReader();
      rd.onload = function (e) { img.src = e.target.result; img.style.display = 'block'; };
      rd.readAsDataURL(f);
    });
  }
  pickFile($('id_camera'));

  // ---- keep dates sane
  $('check_in').addEventListener('change', function () {
    var d = new Date($('check_in').value); if (isNaN(d)) return; d.setDate(d.getDate() + 1);
    var min = d.toISOString().slice(0, 10); $('check_out').min = min;
    if (!$('check_out').value || $('check_out').value < min) $('check_out').value = min;
  });

  // ---- suggestions for beds/breakfast until the guest edits them
  $('extra_beds').addEventListener('input', function () { touchedBeds = true; });
  $('breakfast').addEventListener('input', function () { touchedBf = true; });
  $('guests').addEventListener('input', function () {
    var g = Math.max(1, Math.min(capMax, parseInt($('guests').value, 10) || 1));
    if (!touchedBeds) $('extra_beds').value = Math.max(0, g - capMin);
    if (!touchedBf) $('breakfast').value = Math.min(g, freeBf);
  });

  // ---- live quote from the server (the server re-checks everything on submit)
  function refresh() {
    var p = new URLSearchParams({
      room_id: form.dataset.room, check_in: $('check_in').value, check_out: $('check_out').value,
      guests: $('guests').value || 0, extra_beds: $('extra_beds').value || 0, breakfast: $('breakfast').value || 0
    });
    fetch(form.dataset.api + '?' + p.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(render).catch(function () {
      $('sumBody').textContent = 'Could not load the price. Check your connection.';
    });
  }
  function line(label, value, cls) {
    var d = document.createElement('div'); d.className = 'line ' + (cls || '');
    var a = document.createElement('span'); a.textContent = label;
    var b = document.createElement('span'); b.textContent = value;
    d.appendChild(a); d.appendChild(b); return d;
  }
  function render(res) {
    var body = $('sumBody'), errs = $('sumErrors');
    body.textContent = ''; errs.textContent = '';
    var q = res.quote;
    if (q && q.nights > 0) {
      body.appendChild(line('Room ' + res.room.number + ' · ' + res.room.category, ''));
      body.appendChild(line(q.nights + ' night' + (q.nights > 1 ? 's' : '') + ' × ' + peso(res.room.rate), peso(q.room_charge)));
      var beds = parseInt($('extra_beds').value, 10) || 0;
      if (beds > 0) body.appendChild(line(beds + ' extra bed' + (beds > 1 ? 's' : ''), peso(q.extra_bed_charge)));
      var bf = parseInt($('breakfast').value, 10) || 0;
      if (bf > 0) {
        body.appendChild(line('Breakfast for ' + bf + ' (' + Math.min(bf, q.breakfast_free) + ' free)',
          q.breakfast_extra_persons > 0 ? peso(q.breakfast_charge) : 'Free'));
      }
      if (q.tax_amount > 0) body.appendChild(line('Taxes and fees', peso(q.tax_amount)));
      body.appendChild(line('Total', peso(q.total), 'total'));
    } else {
      body.textContent = 'Enter your dates to see the total.';
    }
    (res.errors || []).forEach(function (m) { var li = document.createElement('li'); li.textContent = m; errs.appendChild(li); });
    var note = $('availNote');
    var unavailable = (res.errors || []).some(function (m) { return /not available/.test(m); });
    note.className = 'mt-3 mb-0 small ' + (unavailable ? 'text-danger' : 'text-success');
    note.textContent = unavailable ? 'This room is not free for these dates.' : (q && q.nights > 0 && res.ok ? 'This room is free for these dates.' : '');
    lastOk = !!res.ok;
    $('submitBtn').disabled = !lastOk;
  }
  ['check_in', 'check_out', 'guests', 'extra_beds', 'breakfast'].forEach(function (id) {
    $(id).addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(refresh, 250); });
    $(id).addEventListener('change', function () { clearTimeout(timer); timer = setTimeout(refresh, 100); });
  });
  form.addEventListener('submit', function (e) {
    var f = $('id_camera').files && $('id_camera').files[0];
    var msgs = [];
    if (($('full_name').value || '').trim().length < 2) msgs.push('Enter your full name.');
    if (($('phone').value || '').replace(/\D/g, '').length < 7) msgs.push('Enter an active phone number.');
    if (!f) msgs.push('Scan one valid ID with the camera.');
    if (!$('agree').checked) msgs.push('Tick the box to confirm this is a booking request.');
    if (msgs.length) {
      e.preventDefault();
      var errs = $('sumErrors'); errs.textContent = '';
      msgs.forEach(function (m) { var li = document.createElement('li'); li.textContent = m; errs.appendChild(li); });
      errs.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  });
  refresh();
})();
