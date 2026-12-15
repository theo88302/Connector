// Live chat: sending, voice messages, "typing…" / "recording…" indicators, read ticks, presence.
(function () {
  var root = document.getElementById('chat');
  if (!root) return;
  var WITH = +root.dataset.with, ME = +root.dataset.me, T = JSON.parse(root.dataset.t);
  var last = +root.dataset.last;
  var $ = function (id) { return document.getElementById(id); };
  var body = $('chatBody'), input = $('chatInput'), live = $('chatLive'), status = $('chatStatus');
  var seen = {};
  [].forEach.call(body.querySelectorAll('.msg'), function (m) { seen[m.dataset.id] = true; });

  function post(action, data) {
    var fd = new FormData(); for (var k in data) fd.append(k, data[k]);
    return fetch('chat_api.php?action=' + action, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  var checkIco = '<svg class="ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
  var checksIco = '<svg class="ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 12.5l4.5 4.5L15 8"/><path d="M9 13l3.5 3.5L22 7"/></svg>';
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML.replace(/\n/g, '<br>'); }
  function nearBottom() { return body.scrollHeight - body.scrollTop - body.clientHeight < 140; }
  function toBottom() { body.scrollTop = body.scrollHeight; }

  function bubble(m) {
    var e = $('chatEmpty'); if (e) e.remove();
    var div = document.createElement('div');
    div.className = 'msg ' + (m.mine ? 'me' : 'them'); div.dataset.id = m.id;
    var inner = m.voice ? '<audio controls preload="none" src="chat_api.php?action=file&id=' + m.id + '"></audio>' : '<span class="txt">' + esc(m.body) + '</span>';
    var ticks = m.mine ? '<span class="ticks ' + (m.read ? 'read' : 'sent') + '" data-tick="' + m.id + '">' + (m.read ? checksIco : checkIco) + '<em>' + (m.read ? T.read : T.sent) + '</em></span>' : '';
    div.innerHTML = '<div class="bubble">' + inner + '<span class="meta">' + m.time + ticks + '</span></div>';
    body.appendChild(div);
  }
  function add(list) {
    var stick = nearBottom(), any = false;
    list.forEach(function (m) {
      if (seen[m.id]) return; seen[m.id] = true; bubble(m); any = true; if (m.id > last) last = m.id;
    });
    if (any && (stick || list.some(function (m) { return m.mine; }))) toBottom();
  }
  function markRead(ids) {
    ids.forEach(function (id) {
      var t = body.querySelector('[data-tick="' + id + '"]');
      if (t && !t.classList.contains('read')) { t.className = 'ticks read'; t.innerHTML = checksIco + '<em>' + T.read + '</em>'; }
    });
  }

  /* ---------- tell the other person what I am doing ---------- */
  var lastSent = 0, idleTimer = null, mode = 'idle';
  function tell(state) {
    var now = Date.now();
    if (state === mode && state !== 'idle' && now - lastSent < 2500) return;   // refresh every 2.5 s while it lasts
    mode = state; lastSent = now;
    post('typing', { to: WITH, state: state }).catch(function () {});
  }
  input.addEventListener('input', function () {
    input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 140) + 'px';
    if (input.value.trim() === '') { tell('idle'); return; }
    tell('typing');
    clearTimeout(idleTimer); idleTimer = setTimeout(function () { tell('idle'); }, 3500);   // stopped typing
  });

  /* ---------- send text ---------- */
  function sendText() {
    var v = input.value.trim(); if (!v) return;
    input.value = ''; input.style.height = 'auto'; clearTimeout(idleTimer); mode = 'idle';
    post('send', { to: WITH, body: v }).then(function (d) { if (d.ok) add([d.message]); });
  }
  $('chatForm').addEventListener('submit', function (e) { e.preventDefault(); sendText(); });
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendText(); } });

  /* ---------- voice message ---------- */
  var rec = null, chunks = [], recTimer = null, recSecs = 0, recKeep = null, cancelled = false;
  var bar = $('recBar'), form = $('chatForm');
  function fmt(s) { return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); }
  function stopRecUI() {
    clearInterval(recTimer); clearInterval(recKeep); bar.classList.add('hidden'); form.classList.remove('hidden'); tell('idle');
  }
  $('chatMic').addEventListener('click', function () {
    if (!navigator.mediaDevices || !window.MediaRecorder) { alert('Voice recording needs https:// or http://localhost and a modern browser.'); return; }
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (s) {
      chunks = []; cancelled = false; rec = new MediaRecorder(s);
      rec.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
      rec.onstop = function () {
        s.getTracks().forEach(function (t) { t.stop(); });
        if (cancelled || !chunks.length) return;
        var type = rec.mimeType || 'audio/webm';
        var ext = type.indexOf('mp4') > -1 ? 'm4a' : (type.indexOf('ogg') > -1 ? 'ogg' : 'webm');
        var fd = new FormData(); fd.append('to', WITH); fd.append('voice', new File(chunks, 'voice.' + ext, { type: type }));
        fetch('chat_api.php?action=send_voice', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
          .then(function (d) { if (d.ok) add([d.message]); });
      };
      rec.start(); recSecs = 0; $('recClock').textContent = '00:00';
      bar.classList.remove('hidden'); form.classList.add('hidden');
      tell('recording');                                           // the other person now sees "recording a voice message…"
      recKeep = setInterval(function () { tell('recording'); }, 2500);
      recTimer = setInterval(function () { recSecs++; $('recClock').textContent = fmt(recSecs); }, 1000);
    }).catch(function () { alert('Microphone permission was denied.'); });
  });
  $('recCancel').addEventListener('click', function () { cancelled = true; if (rec && rec.state !== 'inactive') rec.stop(); stopRecUI(); });
  $('recSend').addEventListener('click', function () { cancelled = false; if (rec && rec.state !== 'inactive') rec.stop(); stopRecUI(); });
  window.addEventListener('pagehide', function () {
    if (navigator.sendBeacon) { var fd = new FormData(); fd.append('to', WITH); fd.append('state', 'idle'); navigator.sendBeacon('chat_api.php?action=typing', fd); }
  });

  /* ---------- poll: new messages, ticks, typing, presence ---------- */
  function poll() {
    var vis = document.visibilityState === 'visible' ? 1 : 0;
    fetch('chat_api.php?action=poll&with=' + WITH + '&since=' + last + '&visible=' + vis, { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.error) return;
        add(d.messages || []); markRead(d.reads || []);
        if (d.typing) {                                           // "Aline is typing…" / "recording a voice message…"
          live.textContent = (d.typing === 'recording' ? '🎙 ' : '✍ ') + (d.typing === 'recording' ? T.recording : T.typing);
          live.classList.remove('hidden'); status.classList.add('hidden');
        } else { live.classList.add('hidden'); status.classList.remove('hidden'); }
        var p = status.querySelector('.presence');
        if (p && d.presence) { p.classList.toggle('is-on', d.presence.on); p.classList.toggle('is-off', !d.presence.on); p.querySelector('.ptxt').textContent = d.presence.text; }
      })
      .catch(function () {})
      .then(function () { setTimeout(poll, 1200); });
  }
  toBottom(); poll();
})();
