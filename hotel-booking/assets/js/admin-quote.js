(function () {
  var form = document.getElementById('adminBook');
  if (!form) return;
  var box = document.getElementById('quoteBox'), errs = document.getElementById('quoteErrors'), timer = null;
  var peso = function (n) { return '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  function val(n) { var el = form.elements[n]; return el ? el.value : ''; }
  function row(label, value, bold) {
    var d = document.createElement('div'); d.className = 'd-flex justify-content-between py-1 border-bottom' + (bold ? ' fw-bold' : '');
    var a = document.createElement('span'), b = document.createElement('span'); a.textContent = label; b.textContent = value; d.appendChild(a); d.appendChild(b); return d;
  }
  function refresh() {
    var p = new URLSearchParams({ room_id: val('room_id'), check_in: val('check_in'), check_out: val('check_out'), guests: val('guests') || 0,
      extra_beds: val('extra_beds') || 0, breakfast: val('breakfast') || 0, exclude: form.dataset.exclude || '' });
    fetch(form.dataset.api + '?' + p.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
      box.textContent = ''; errs.textContent = '';
      var q = res.quote;
      if (q && q.nights > 0) {
        box.appendChild(row(q.nights + ' night(s) room charge', peso(q.room_charge)));
        if (q.extra_bed_charge > 0) box.appendChild(row('Extra beds', peso(q.extra_bed_charge)));
        box.appendChild(row('Breakfast (' + q.breakfast_free + ' free per day)', q.breakfast_charge > 0 ? peso(q.breakfast_charge) : 'Free'));
        if (q.tax_amount > 0) box.appendChild(row('Taxes and fees', peso(q.tax_amount)));
        box.appendChild(row('Total', peso(q.total), true));
      }
      (res.errors || []).forEach(function (m) { var li = document.createElement('li'); li.textContent = m; errs.appendChild(li); });
    });
  }
  ['room_id', 'check_in', 'check_out', 'guests', 'extra_beds', 'breakfast'].forEach(function (n) {
    var el = form.elements[n]; if (!el) return;
    el.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(refresh, 250); });
    el.addEventListener('change', refresh);
  });
  refresh();
})();
