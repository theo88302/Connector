// Runs on every logged-in page. Every 3 seconds it asks check_new_messages.php for:
//  - unread letters (red badge + sound + auto-reload on the Inbox page)
//  - an incoming call (full-screen popup with Answer / Decline and a REAL ringing sound)
//  - missed calls (red badge on "Calls" + a message when a new one arrives)
(function () {
  var body = document.body;
  var last = parseInt(body.dataset.lastId || '0', 10);
  var baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
  var ctx = null, shownCall = 0, declined = {}, missedSeen = null;
  var box = document.getElementById('incoming');
  var hint = document.getElementById('incHint');
  var ring = new Audio('assets/ringtone.wav'); ring.loop = true; ring.preload = 'auto';
  var ringing = false, vib = null;
  var lastAct = Date.now(), chatLast = null;

  /* ---------- presence heartbeat: "Online" only while the person really uses the site ---------- */
  ['mousemove', 'keydown', 'touchstart', 'scroll', 'click'].forEach(function (ev) {
    document.addEventListener(ev, function () { lastAct = Date.now(); }, { passive: true });
  });
  function isActive() { return document.visibilityState === 'visible' && Date.now() - lastAct < 5 * 60 * 1000; }   // idle 5 min => stops counting as online

  function audio() {
    try { ctx = ctx || new (window.AudioContext || window.webkitAudioContext)(); if (ctx.state === 'suspended') ctx.resume(); } catch (e) {}
    return ctx;
  }
  function tone(freq, start, dur, vol) {
    var c = audio(); if (!c) return;
    var o = c.createOscillator(), g = c.createGain();
    o.type = 'sine'; o.frequency.value = freq;
    g.gain.setValueAtTime(vol, c.currentTime + start);
    g.gain.exponentialRampToValueAtTime(0.001, c.currentTime + start + dur);
    o.connect(g); g.connect(c.destination); o.start(c.currentTime + start); o.stop(c.currentTime + start + dur);
  }
  function beep() { tone(880, 0, 0.25, 0.18); tone(1175, 0.18, 0.3, 0.18); }

  /* ---------- ringing sound ---------- */
  function startRing() {
    ringing = true;
    var p = ring.play();
    if (p && p.catch) p.catch(function () {            // browser blocked sound until the person touches the page
      if (hint) hint.classList.remove('hidden');
    });
    if (navigator.vibrate) { navigator.vibrate([500, 300, 500, 1500]); vib = setInterval(function () { navigator.vibrate([500, 300, 500]); }, 3200); }
  }
  function stopRing() {
    ringing = false; ring.pause(); try { ring.currentTime = 0; } catch (e) {}
    if (hint) hint.classList.add('hidden');
    if (vib) { clearInterval(vib); vib = null; if (navigator.vibrate) navigator.vibrate(0); }
  }
  // first touch/click anywhere unlocks sound; if a call is already ringing, start the sound right then
  ['click', 'touchstart', 'keydown'].forEach(function (ev) {
    document.addEventListener(ev, function () {
      audio();
      if (ringing && ring.paused) ring.play().then(function () { if (hint) hint.classList.add('hidden'); }).catch(function () {});
    }, { passive: true });
  });

  function setBadge(n) {
    document.querySelectorAll('.inbox-badge').forEach(function (b) { b.textContent = n; b.style.display = n > 0 ? 'inline-flex' : 'none'; });
    document.title = (n > 0 ? '(' + n + ') ' : '') + baseTitle;
  }
  function setMissedBadge(n) {
    document.querySelectorAll('.calls-badge').forEach(function (b) { b.textContent = n; b.style.display = n > 0 ? 'inline-flex' : 'none'; });
  }
  function toast(text) {
    var t = document.getElementById('toast'); if (!t) return;
    t.textContent = '📞 ' + text; t.classList.remove('hidden');
    clearTimeout(t._h); t._h = setTimeout(function () { t.classList.add('hidden'); }, 8000);
  }

  /* ---------- incoming call popup ---------- */
  function showCall(c) {
    if (shownCall === c.id) return;
    shownCall = c.id;
    document.getElementById('incType').textContent = c.type === 'video' ? box.dataset.tVideo : box.dataset.tAudio;
    document.getElementById('incName').textContent = c.name;
    document.getElementById('incSub').textContent = box.dataset.tSub + (c.group ? ' (group)' : '');
    var av = document.getElementById('incAvatar');
    av.innerHTML = c.avatar ? '<img class="avatar" style="width:110px;height:110px" src="' + c.avatar + '" alt="">'
      : '<span class="avatar avatar-letter" style="width:110px;height:110px;font-size:50px">' + c.name.charAt(0).toUpperCase() + '</span>';
    document.getElementById('incAnswer').href = 'call.php?id=' + c.id + '&join=1';
    box.classList.remove('hidden');
    startRing();
  }
  function hideCall() {
    shownCall = 0; stopRing();
    if (box) box.classList.add('hidden');
  }
  if (box) {
    document.getElementById('incDecline').addEventListener('click', function () {
      var id = shownCall; declined[id] = true; hideCall();
      var fd = new FormData(); fd.append('call_id', id);
      fetch('call_api.php?action=decline&call_id=' + id, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
    });
    document.getElementById('incAnswer').addEventListener('click', stopRing);
  }

  function poll() {
    fetch('check_new_messages.php?active=' + (isActive() ? 1 : 0), { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d) return;
        setBadge(d.unread);
        if (d.latest_id > last) {
          last = d.latest_id; beep();
          if (body.dataset.page === 'inbox') window.location.reload();   // new letter appears without a manual refresh
        }
        if (d.chat) {
          document.querySelectorAll('.chat-badge').forEach(function (b) { if (!b.closest('.chat-list')) { b.textContent = d.chat.unread; b.style.display = d.chat.unread > 0 ? 'inline-flex' : 'none'; } });
          if (chatLast !== null && d.chat.latest > chatLast && body.dataset.page !== 'chat') beep();
          chatLast = d.chat.latest;
        }
        if (box) {
          if (d.call && !declined[d.call.id]) showCall(d.call); else if (!d.call) hideCall();
        }
        if (d.missed) {
          setMissedBadge(d.missed.count);
          var t = document.getElementById('toast');
          if (missedSeen !== null && d.missed.count > missedSeen && t) toast(t.dataset.tMissed + ' ' + (d.missed.name || ''));
          missedSeen = d.missed.count;
          if (body.dataset.page === 'calls' && d.missed.count > 0) window.location.reload();   // show the new missed call in the list
        }
      })
      .catch(function () {});
  }
  /* ---------- refresh "Online / Active 20 min ago" labels on this page every 20 s ---------- */
  function refreshPresence() {
    var els = document.querySelectorAll('[data-presence]'); if (!els.length) return;
    var ids = {}; [].forEach.call(els, function (e) { ids[e.dataset.presence] = 1; });
    fetch('presence_api.php?ids=' + Object.keys(ids).join(','), { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        [].forEach.call(document.querySelectorAll('[data-presence]'), function (e) {
          var p = d[e.dataset.presence]; if (!p) return;
          e.classList.toggle('is-on', p.on); e.classList.toggle('is-off', !p.on);
          var t = e.querySelector('.ptxt'); if (t) t.textContent = p.text;
        });
      }).catch(function () {});
  }
  setInterval(refreshPresence, 20000);
  // My letters: show "Read / Not read yet" changes without a manual refresh
  if (body.dataset.page === 'letters') setInterval(function () { if (document.visibilityState === 'visible') window.location.reload(); }, 20000);

  setBadge(parseInt((document.querySelector('.inbox-badge') || {}).textContent || '0', 10) || 0);
  poll();
  setInterval(poll, 3000);
})();
