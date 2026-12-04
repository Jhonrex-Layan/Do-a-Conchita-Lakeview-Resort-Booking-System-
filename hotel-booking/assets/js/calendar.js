(function () {
  var el = document.getElementById('calendar');
  if (!el) return;
  var api = el.dataset.api, sel = document.getElementById('view');
  var cal = new FullCalendar.Calendar(el, {
    initialView: 'dayGridMonth',
    height: 'auto',
    firstDay: 0,
    headerToolbar: { left: 'prev,next today', center: 'title', right: '' },
    events: function (info, ok, fail) {
      var parts = sel ? sel.value.split(':') : [el.dataset.mode || 'all', '0'];
      var url = api + '?mode=' + parts[0] + '&id=' + parts[1] + '&start=' + info.startStr.slice(0, 10) + '&end=' + info.endStr.slice(0, 10);
      fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(ok).catch(fail);
    }
  });
  cal.render();
  if (sel) sel.addEventListener('change', function () { cal.refetchEvents(); });
})();
