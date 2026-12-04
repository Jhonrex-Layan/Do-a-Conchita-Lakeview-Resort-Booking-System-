<?php
/** ID picture widget: live camera scan only. Posts id_camera. Needs assets/js/id-scan.js. */
$idTitle = $idTitle ?? 'One valid government-issued ID';
?>
<div class="upload-box" data-id-scan>
  <div class="fw-semibold mb-1"><?= e($idTitle) ?> <span class="text-danger">(required)</span></div>
  <p class="small text-muted mb-2">Scan the front of your ID with your camera. Only our authorised staff can see it.</p>
  <div class="d-flex flex-wrap gap-2 mb-2">
    <button type="button" class="btn btn-oxblood" id="scanStart"><i class="bi bi-camera-video"></i> Scan ID with camera</button>
  </div>
  <div id="scanStage" class="mb-2" hidden>
    <div class="scan-video-wrap"><video id="scanVideo" playsinline muted autoplay></video><div class="scan-guide" aria-hidden="true"></div></div>
    <div class="d-flex gap-2 mt-2">
      <button type="button" class="btn btn-oxblood" id="scanCapture"><i class="bi bi-record-circle"></i> Capture</button>
      <button type="button" class="btn btn-outline-secondary" id="scanCancel">Cancel</button>
    </div>
    <div class="small text-muted mt-1">Fit the whole ID inside the frame, avoid glare, hold steady, then press Capture.</div>
  </div>
  <input class="visually-hidden" type="file" id="id_camera" name="id_camera" accept="image/jpeg,image/png" tabindex="-1">
  <div id="idName" class="small mb-2" aria-live="polite">No picture chosen yet.</div>
  <img id="idPreview" class="id-preview" alt="Preview of the ID picture you chose">
</div>
