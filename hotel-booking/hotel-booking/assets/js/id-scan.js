(function () {
  var start = document.getElementById('scanStart');
  if (!start) return;
  var $ = function (id) { return document.getElementById(id); };
  var stage = $('scanStage'), video = $('scanVideo'), cam = $('id_camera'), nm = $('idName'), img = $('idPreview');
  var stream = null;

  // Live scanning needs a camera API, File/DataTransfer support and a secure page (https or localhost).
  var canScan = window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.DataTransfer && window.File;
  if (!canScan) { start.disabled = true; nm.textContent = 'Camera scanning needs a camera and a secure page (https or localhost).'; }

  // The booking page already previews the chosen picture; other pages (e.g. re-sending an ID) get a preview here.
  if (!$('bookForm')) {
    cam.addEventListener('change', function () {
      var f = cam.files && cam.files[0];
      if (!f) { img.style.display = 'none'; nm.textContent = 'No picture chosen yet.'; return; }
      if (!/^image\/(jpeg|png)$/.test(f.type)) { nm.textContent = 'That file is not a JPG or PNG picture.'; cam.value = ''; img.style.display = 'none'; return; }
      if (f.size > 5 * 1024 * 1024) { nm.textContent = 'That picture is larger than 5 MB. Scan it again.'; cam.value = ''; img.style.display = 'none'; return; }
      nm.textContent = f.name + ' (' + Math.round(f.size / 1024) + ' KB)';
      var rd = new FileReader();
      rd.onload = function (e) { img.src = e.target.result; img.style.display = 'block'; };
      rd.readAsDataURL(f);
    });
  }

  function stop() {
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    video.srcObject = null;
    stage.hidden = true;
  }

  start.addEventListener('click', function () {
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false })
      .then(function (s) {
        stream = s; video.srcObject = s; stage.hidden = false;
        if (video.play) video.play().catch(function () {});
      })
      .catch(function () {
        nm.textContent = 'The camera could not be opened. Allow camera access and try again.';
      });
  });

  $('scanCapture').addEventListener('click', function () {
    var w = video.videoWidth, h = video.videoHeight;
    if (!w || !h) { nm.textContent = 'The camera is not ready yet. Wait a second and try again.'; return; }
    var scale = Math.min(1, 1600 / w), c = document.createElement('canvas');
    c.width = Math.round(w * scale); c.height = Math.round(h * scale);
    c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
    c.toBlob(function (blob) {
      if (!blob) { nm.textContent = 'The picture could not be captured. Try again.'; return; }
      var file = new File([blob], 'id-scan-' + Date.now() + '.jpg', { type: 'image/jpeg' });
      var dt = new DataTransfer(); dt.items.add(file);
      cam.files = dt.files;
      cam.dispatchEvent(new Event('change', { bubbles: true }));   // runs the preview
      stop();
    }, 'image/jpeg', 0.9);
  });

  $('scanCancel').addEventListener('click', stop);
  window.addEventListener('pagehide', stop);
})();
