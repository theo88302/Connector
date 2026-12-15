(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* ---- live clock: always shows the current date and time ---- */
  var loc = document.documentElement.lang === 'fr' ? 'fr-FR' : 'en-GB';
  function tick() {
    var d = new Date();
    var time = d.toLocaleTimeString(loc, { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
    var date = d.toLocaleDateString(loc, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
    $$('#clockTime').forEach(function (n) { n.textContent = time; });
    $$('#clockDate').forEach(function (n) { n.textContent = date; });
    $$('#clockInline').forEach(function (n) { n.textContent = date + ' · ' + time; });
  }
  tick(); setInterval(tick, 1000);

  /* ---- show / hide password (eye icon) ---- */
  $$('[data-eye]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.dataset.eye);
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.classList.toggle('showing', show);          // CSS shows the "eye" or the "eye with a slash"
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  });

  /* ---- login: the id field label follows the chosen role ---- */
  var role = $('#loginRole'), label = $('#identLabel');
  if (role && label) {
    role.addEventListener('change', function () {
      label.textContent = (role.value === 'sponsor' ? label.dataset.sponsor : label.dataset.child) + ' *';
    });
  }

  /* ---- confirm dialogs on forms marked data-confirm ---- */
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
  });

  /* ---- mobile sidebar ---- */
  var burger = $('#burger'), side = $('#sidebar');
  if (burger && side) burger.addEventListener('click', function () { side.classList.toggle('open'); });

  /* ---- Instagram-style avatar menu ---- */
  var abtn = $('#avatarBtn'), menu = $('#avatarMenu'), back = $('#sheetBackdrop');
  function toggleMenu(open) { if (!menu) return; menu.classList.toggle('hidden', !open); back.classList.toggle('hidden', !open); }
  if (abtn && menu) {
    abtn.addEventListener('click', function () { toggleMenu(menu.classList.contains('hidden')); });
    back.addEventListener('click', function () { toggleMenu(false); });
    $('#menuCancel').addEventListener('click', function () { toggleMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') toggleMenu(false); });
    var picInput = $('#picInput');
    $('#changePicBtn').addEventListener('click', function () { picInput.click(); });
    picInput.addEventListener('change', function () { if (picInput.files.length) $('#picForm').submit(); });
  }

  /* ---- registration: live "is it free?" messages ---- */
  var timers = {};
  $$('[data-check]').forEach(function (inp) {
    var kind = inp.dataset.check, msg = $('.live-msg[data-for="' + kind + '"]');
    if (!msg) return;
    function run() {
      var v = inp.value.trim();
      if (!v) { msg.textContent = ''; msg.className = 'live-msg'; return; }
      var method = ($('input[name="contact_method"]:checked') || {}).value || '';
      fetch('check_availability.php?field=' + kind + '&method=' + method + '&value=' + encodeURIComponent(v), { cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (d) { msg.textContent = d.message || ''; msg.className = 'live-msg ' + (d.state || ''); })
        .catch(function () {});
    }
    // username / child number: while typing. contact (needs a DNS lookup): when leaving the field.
    inp.addEventListener(kind === 'contact' ? 'blur' : 'input', function () {
      clearTimeout(timers[kind]); timers[kind] = setTimeout(run, kind === 'contact' ? 0 : 350);
    });
    inp._run = run;
  });

  /* ---- sponsor registration: Email / Phone tabs ---- */
  var contact = $('#contact_info'), hint = $('#contactHint'), cico = $('#contactIco');
  $$('input[name="contact_method"]').forEach(function (r) {
    r.addEventListener('change', function () {
      var phone = r.value === 'phone';
      contact.placeholder = phone ? contact.dataset.phPhone : contact.dataset.phEmail;
      contact.inputMode = phone ? 'tel' : 'email';
      hint.textContent = phone ? hint.dataset.phone : hint.dataset.email;
      if (cico) cico.style.opacity = '.6';
      if (contact.value && contact._run) contact._run();
      contact.focus();
    });
  });

  /* ---- verification code: copy / paste helpers ---- */
  var copyBtn = $('#copyCode'), codeEl = $('#testCode'), codeIn = $('#codeInput'), pasteBtn = $('#pasteCode');
  function digits(s) { return (s || '').replace(/\D/g, '').slice(0, 6); }
  if (copyBtn && codeEl) copyBtn.addEventListener('click', function () {
    var txt = codeEl.textContent.trim(), span = copyBtn.querySelector('span'), old = span.textContent;
    function done() { span.textContent = copyBtn.dataset.done; setTimeout(function () { span.textContent = old; }, 2000); }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(done, function () { fallbackCopy(txt); done(); });
    else { fallbackCopy(txt); done(); }
  });
  function fallbackCopy(txt) {
    var ta = document.createElement('textarea'); ta.value = txt; document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); } catch (e) {} ta.remove();
  }
  if (codeIn) {
    codeIn.addEventListener('paste', function (e) {            // "123 456", "123-456" or a whole sentence still works
      var t = (e.clipboardData || window.clipboardData).getData('text');
      e.preventDefault(); codeIn.value = digits(t);
    });
    codeIn.addEventListener('input', function () { codeIn.value = digits(codeIn.value); });
  }
  if (pasteBtn && codeIn) pasteBtn.addEventListener('click', function () {
    if (navigator.clipboard && navigator.clipboard.readText) {
      navigator.clipboard.readText().then(function (t) { codeIn.value = digits(t); codeIn.focus(); })
        .catch(function () { alert(pasteBtn.dataset.fail); codeIn.focus(); });
    } else { alert(pasteBtn.dataset.fail); codeIn.focus(); }
  });

  /* ---- registration picture: file preview + camera ---- */
  var preview = $('#picPreview'), fileIn = $('#picFile'), camData = $('#cameraData');
  function showImg(src) { if (preview) preview.innerHTML = '<img src="' + src + '" alt="">'; }
  if (fileIn) fileIn.addEventListener('change', function () {
    if (fileIn.files[0]) { showImg(URL.createObjectURL(fileIn.files[0])); camData.value = ''; }
  });
  var stream = null;
  var camStart = $('#camStart'), camBox = $('#camBox'), camVideo = $('#camVideo'), camShot = $('#camShot'), canvas = $('#camCanvas');
  function stopCam() { if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; } if (camBox) camBox.classList.add('hidden'); }
  if (camStart) camStart.addEventListener('click', function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { alert('Camera is not available in this browser (use https or localhost).'); return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false }).then(function (s) {
      stream = s; camVideo.srcObject = s; camBox.classList.remove('hidden');
    }).catch(function () { alert('Camera permission was denied.'); });
  });
  if (camShot) camShot.addEventListener('click', function () {
    var w = camVideo.videoWidth || 480, h = camVideo.videoHeight || 480, s = Math.min(w, h);
    canvas.width = 480; canvas.height = 480;
    canvas.getContext('2d').drawImage(camVideo, (w - s) / 2, (h - s) / 2, s, s, 0, 0, 480, 480);
    var url = canvas.toDataURL('image/jpeg', 0.85);
    camData.value = url; if (fileIn) fileIn.value = '';
    showImg(url); stopCam();
  });

  /* ---- search page: tick people to start a group call ---- */
  var gbar = $('#groupBar');
  if (gbar) {
    var boxes = $$('.pick-box');
    function upd() {
      var n = boxes.filter(function (b) { return b.checked; }).length;
      $('#groupCount').textContent = n; gbar.classList.toggle('hidden', n === 0);
      boxes.forEach(function (b) { b.closest('.person').classList.toggle('picked', b.checked); });
    }
    boxes.forEach(function (b) { b.addEventListener('change', upd); });
  }

  /* ---- write letter: attachment preview ---- */
  var att = $('#attachInput'), box = $('#attachPreview');
  if (att && box) att.addEventListener('change', function () {
    box.innerHTML = '';
    var f = att.files[0]; if (!f) return;
    var url = URL.createObjectURL(f), el;
    if (f.type.indexOf('image/') === 0) { el = document.createElement('img'); el.src = url; }
    else if (f.type.indexOf('audio/') === 0) { el = document.createElement('audio'); el.controls = true; el.src = url; }
    else if (f.type.indexOf('video/') === 0) { el = document.createElement('video'); el.controls = true; el.src = url; }
    else if (f.type === 'application/pdf') { el = document.createElement('iframe'); el.src = url; el.className = 'pdf-frame'; }
    if (el) box.appendChild(el);
    var info = document.createElement('div');
    info.className = 'small muted';
    info.textContent = f.name + ' (' + (f.size / 1048576).toFixed(2) + ' MB)';
    box.appendChild(info);
  });

  /* ---- write letter: voice recording with timer and "record again" ---- */
  var rs = $('#recStart'), rp = $('#recStop'), rstat = $('#recStatus'), rtime = $('#recTime'), vin = $('#voiceInput'), vprev = $('#voicePreview'), ragain = $('#recAgain');
  var rec = null, chunks = [], rtimer = null, rsec = 0;
  function fmt(s) { return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); }
  if (rs) rs.addEventListener('click', function () {
    if (!navigator.mediaDevices || !window.MediaRecorder) { alert('Voice recording is not supported in this browser (use https or localhost).'); return; }
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (s) {
      chunks = []; rec = new MediaRecorder(s);
      rec.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
      rec.onstop = function () {
        s.getTracks().forEach(function (t) { t.stop(); });
        clearInterval(rtimer);
        var type = rec.mimeType || 'audio/webm';
        var ext = type.indexOf('mp4') > -1 ? 'm4a' : (type.indexOf('ogg') > -1 ? 'ogg' : 'webm');
        var file = new File(chunks, 'voice-message.' + ext, { type: type });
        var dt = new DataTransfer(); dt.items.add(file); vin.files = dt.files;
        vprev.src = URL.createObjectURL(file); vprev.classList.remove('hidden'); ragain.classList.remove('hidden');
        rstat.textContent = ''; rtime.classList.add('hidden');
      };
      rec.start(); rsec = 0; rtime.textContent = '00:00'; rtime.classList.remove('hidden');
      rtimer = setInterval(function () { rsec++; rtime.textContent = fmt(rsec); }, 1000);
      rs.classList.add('hidden'); rp.classList.remove('hidden'); rstat.textContent = '● ' + rstat.dataset.text;
      vprev.classList.add('hidden'); ragain.classList.add('hidden');
    }).catch(function () { alert('Microphone permission was denied.'); });
  });
  if (rp) rp.addEventListener('click', function () {
    if (rec && rec.state !== 'inactive') rec.stop();
    rp.classList.add('hidden'); rs.classList.remove('hidden');
  });
  if (ragain) ragain.addEventListener('click', function () {
    vin.value = ''; vprev.classList.add('hidden'); vprev.removeAttribute('src'); ragain.classList.add('hidden'); rs.click();
  });

  /* ---- big uploads: show "Sending…" and avoid double submit ---- */
  var lf = $('#letterForm'), sb = $('#sendBtn');
  if (lf && sb) lf.addEventListener('submit', function () { sb.disabled = true; sb.textContent = sb.dataset.sending; });

  /* ---- flash messages fade away after a few seconds ---- */
  $$('.alert-ok').forEach(function (a) { setTimeout(function () { a.style.display = 'none'; }, 9000); });
})();
