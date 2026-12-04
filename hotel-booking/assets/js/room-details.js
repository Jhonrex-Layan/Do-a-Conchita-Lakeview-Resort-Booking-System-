(function () {
  // Live price on the room details page. The server (api/quote.php) does the real maths; this only shows it.
  var f = document.getElementById('rdForm');
  if (!f) return;
  var $ = function (id) { return document.getElementById(id); };
  var ci = $('rdCi'), co = $('rdCo'), gs = $('rdGuests'), bd = $('rdBeds');
  var bedPrice = parseFloat(f.dataset.bed), capMin = parseInt(f.dataset.capMin, 10), timer = null;
  var money = function (n) { n = Number(n) || 0; return '₱' + n.toLocaleString('en-US', { maximumFractionDigits: n % 1 ? 2 : 0 }); };
  var iso = function (d) { return d.toISOString().slice(0, 10); };

  function fixDates() {
    if (!ci.value) return;
    co.min = iso(new Date(new Date(ci.value).getTime() + 86400000));
    if (!co.value || co.value <= ci.value) co.value = co.min;
  }
  function update() {
    fixDates();
    var q = new URLSearchParams({ room_id: f.dataset.room, check_in: ci.value, check_out: co.value, guests: gs.value || 1, extra_beds: bd.value || 0, breakfast: 0 });
    fetch(f.dataset.api + '?' + q, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      var t = d.quote || {}, err = $('rdErr'), n = t.nights || 0;
      $('rdRoomLabel').textContent = 'Room (' + money(d.room ? d.room.rate : f.dataset.rate) + ' × ' + n + ' night' + (n === 1 ? '' : 's') + ')';
      $('rdRoom').textContent = money(t.room_charge);
      $('rdBedLabel').textContent = 'Extra bed (' + (parseInt(bd.value, 10) || 0) + ' × ' + money(bedPrice) + ')';
      $('rdBed').textContent = money(t.extra_bed_charge);
      $('rdTotal').textContent = money(t.total);
      var msgs = (d.errors || []).filter(function (m) { return !/breakfast/i.test(m); });
      err.hidden = !msgs.length; err.textContent = msgs.join(' ');
    }).catch(function () {});
  }
  function queue() { clearTimeout(timer); timer = setTimeout(update, 200); }
  gs.addEventListener('input', function () {
    var need = Math.max(0, (parseInt(gs.value, 10) || 0) - capMin);   // suggest the extra beds the party needs
    if (need > (parseInt(bd.value, 10) || 0)) bd.value = Math.min(need, parseInt(f.dataset.maxBeds, 10));
    queue();
  });
  [ci, co, bd].forEach(function (el) { el.addEventListener('input', queue); el.addEventListener('change', queue); });
  fixDates();
})();
