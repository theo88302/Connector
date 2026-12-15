// WebRTC call room. Signalling goes through call_api.php (polling), media goes peer-to-peer.
// Group calls use a "mesh": everyone connects directly to everyone else (works well up to ~6 people).
(function () {
  var root = document.getElementById('room');
  if (!root) return;
  var CID = +root.dataset.call, ME = +root.dataset.me, TYPE = root.dataset.type;
  var T = JSON.parse(root.dataset.t);
  var ICE = { iceServers: [{ urls: 'stun:stun.l.google.com:19302' }, { urls: 'stun:stun1.l.google.com:19302' }] };
  var $ = function (id) { return document.getElementById(id); };

  var local = null, peers = {}, queued = {}, people = {}, lastSig = 0, mySeq = 1, over = false;
  var muted = false, camOff = false;
  // Ringback: what the caller hears while the other person's phone is ringing
  var ringback = new Audio('assets/ringback.wav'); ringback.loop = true;
  function ringbackOn(on) {
    if (on && ringback.paused) { var p = ringback.play(); if (p && p.catch) p.catch(function () {}); }
    if (!on && !ringback.paused) { ringback.pause(); try { ringback.currentTime = 0; } catch (e) {} }
  }
  document.addEventListener('click', function () { if (waitingRing && ringback.paused) ringbackOn(true); }, { passive: true });
  var waitingRing = false;

  /* ---------- tiny API helper ---------- */
  function api(action, data, post) {
    var url = 'call_api.php?action=' + action + '&call_id=' + CID;
    var opt = { credentials: 'same-origin', cache: 'no-store' };
    if (post) {
      var fd = new FormData();
      for (var k in data) fd.append(k, data[k]);
      opt.method = 'POST'; opt.body = fd;
    } else if (data) {
      for (var q in data) url += '&' + q + '=' + encodeURIComponent(data[q]);
    }
    return fetch(url, opt).then(function (r) { return r.json(); });
  }
  function showError(msg) { var b = $('roomError'); b.textContent = msg; b.classList.remove('hidden'); }

  /* ---------- timer: 00:00 until the other person joins, then it counts seconds (synced with the server) ---------- */
  var tBase = null, tAt = 0, helpDefault = $('roomHelp').querySelector('span').textContent;
  function fmtTime(sec) {
    var m = Math.floor(sec / 60), h = Math.floor(m / 60);
    return (h ? h + ':' : '') + String(m % 60).padStart(2, '0') + ':' + String(sec % 60).padStart(2, '0');
  }
  setInterval(function () {
    var sec = tBase === null ? 0 : tBase + Math.floor((Date.now() - tAt) / 1000);
    $('callTimer').textContent = fmtTime(sec);
    $('callTimer').parentNode.classList.toggle('running', tBase !== null);
  }, 250);
  function syncTimer(elapsed) {
    if (elapsed === null || elapsed === undefined) { tBase = null; $('roomHelp').querySelector('span').textContent = T.timerWaiting; return; }
    tBase = +elapsed; tAt = Date.now(); $('roomHelp').querySelector('span').textContent = helpDefault;
  }

  /* ---------- local media ---------- */
  function getMedia() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { showError(T.https); return Promise.resolve(null); }
    var want = { audio: { echoCancellation: true, noiseSuppression: true }, video: TYPE === 'video' ? { width: 640, height: 480 } : false };
    return navigator.mediaDevices.getUserMedia(want).catch(function () {
      // camera refused or missing: continue with sound only
      return navigator.mediaDevices.getUserMedia({ audio: true }).catch(function () { showError(T.denied); return null; });
    });
  }

  /* ---------- tiles ---------- */
  function tileFor(p) {
    var t = $('tile-' + p.id);
    if (!t) {
      t = document.createElement('div');
      t.className = 'tile'; t.id = 'tile-' + p.id;
      t.innerHTML = '<video autoplay playsinline></video><div class="tile-avatar"></div><div class="tile-name"></div><div class="tile-state"></div>';
      $('stage').appendChild(t);
    }
    var av = t.querySelector('.tile-avatar');
    if (!av.dataset.done) {
      av.dataset.done = 1;
      av.innerHTML = p.avatar ? '<img class="avatar" style="width:96px;height:96px" src="' + p.avatar + '" alt="">'
        : '<span class="avatar avatar-letter" style="width:96px;height:96px;font-size:42px">' + (p.name || '?').charAt(0).toUpperCase() + '</span>';
    }
    t.querySelector('.tile-name').textContent = p.name;
    return t;
  }
  function setState(p, text, cls) {
    var t = tileFor(p), s = t.querySelector('.tile-state');
    s.textContent = text; s.className = 'tile-state ' + (cls || '');
  }
  function removeTile(id) { var t = $('tile-' + id); if (t) t.remove(); }

  /* ---------- peer connections ---------- */
  function send(to, type, payload) {
    return api('signal', { to: to, type: type, payload: JSON.stringify(payload) }, true);
  }
  function closePeer(id) {
    if (peers[id]) { try { peers[id].close(); } catch (e) {} delete peers[id]; }
    delete queued[id];
  }
  function createPeer(id, initiator) {
    closePeer(id);
    var pc = new RTCPeerConnection(ICE);
    peers[id] = pc; queued[id] = [];
    if (local) local.getTracks().forEach(function (tr) { pc.addTrack(tr, local); });
    pc.onicecandidate = function (e) { if (e.candidate) send(id, 'candidate', e.candidate); };
    pc.ontrack = function (e) {
      var t = $('tile-' + id); if (!t) return;
      var v = t.querySelector('video');
      v.srcObject = e.streams[0];
      var hasVideo = e.streams[0].getVideoTracks().length > 0;
      t.classList.toggle('has-video', hasVideo);
      v.play && v.play().catch(function () {});
    };
    pc.onconnectionstatechange = function () {
      var p = people[id]; if (!p) return;
      if (pc.connectionState === 'connected') setState(p, T.connected, 'ok');
      else if (pc.connectionState === 'connecting') setState(p, T.connecting, '');
      else if (pc.connectionState === 'failed') setState(p, '⚠', 'bad');
    };
    if (initiator) {
      pc.createOffer().then(function (o) { return pc.setLocalDescription(o).then(function () { return send(id, 'offer', pc.localDescription); }); })
        .catch(function () {});
    }
    return pc;
  }
  function flushIce(id) {
    var pc = peers[id]; if (!pc) return;
    (queued[id] || []).splice(0).forEach(function (c) { pc.addIceCandidate(c).catch(function () {}); });
  }
  function handleSignal(s) {
    var from = +s.from_id, data;
    try { data = JSON.parse(s.payload); } catch (e) { return Promise.resolve(); }
    if (s.type === 'offer') {
      var pc = createPeer(from, false);
      return pc.setRemoteDescription(data).then(function () { flushIce(from); return pc.createAnswer(); })
        .then(function (a) { return pc.setLocalDescription(a).then(function () { return send(from, 'answer', pc.localDescription); }); })
        .catch(function () {});
    }
    var p = peers[from]; if (!p) return Promise.resolve();
    if (s.type === 'answer') return p.setRemoteDescription(data).then(function () { flushIce(from); }).catch(function () {});
    if (s.type === 'candidate') {
      if (p.remoteDescription && p.remoteDescription.type) return p.addIceCandidate(data).catch(function () {});
      queued[from].push(data);
    }
    return Promise.resolve();
  }

  /* ---------- polling loop ---------- */
  function endUI() {
    if (over) return; over = true; ringbackOn(false);
    Object.keys(peers).forEach(closePeer);
    if (local) local.getTracks().forEach(function (t) { t.stop(); });
    $('endedBox').classList.remove('hidden');
    setTimeout(function () { location.href = root.dataset.back; }, 3500);
  }
  function apply(s) {
    if (s.error || s.call.status !== 'active' || s.me.status !== 'joined') { endUI(); return Promise.resolve(); }
    mySeq = s.me.join_seq;
    syncTimer(s.call.elapsed);
    var joined = 0, ringing = 0;
    s.participants.forEach(function (p) {
      people[p.id] = p;
      if (p.id === ME) return;
      var st = p.status;
      if (st === 'joined') {
        joined++;
        tileFor(p);
        if (!peers[p.id] && p.join_seq < mySeq) createPeer(p.id, true);   // I joined later => I start the connection
        if (!peers[p.id]) setState(p, T.connecting, '');
      } else if (st === 'invited') {
        ringing++; tileFor(p); setState(p, T.ringing, 'ring'); closePeer(p.id);
      } else {
        closePeer(p.id);
        if (st === 'declined' || st === 'missed') { tileFor(p); setState(p, T['st_' + st], 'bad'); }
        else removeTile(p.id);
      }
    });
    $('roomStatus').textContent = joined ? T.connected : (ringing ? T.ringing : T.waiting);
    waitingRing = !joined && ringing > 0;          // nobody has answered yet and somebody is still being rung
    ringbackOn(waitingRing);
    $('stage').dataset.count = joined + 1 + ringing;
    // signals must be processed in order
    var chain = Promise.resolve();
    s.signals.forEach(function (sg) { lastSig = Math.max(lastSig, +sg.id); chain = chain.then(function () { return handleSignal(sg); }); });
    return chain;
  }
  function poll() {
    if (over) return;
    api('state', { since: lastSig }).then(apply).catch(function () {}).then(function () { setTimeout(poll, 1200); });
  }

  /* ---------- controls ---------- */
  $('btnMute').addEventListener('click', function () {
    muted = !muted;
    if (local) local.getAudioTracks().forEach(function (t) { t.enabled = !muted; });
    this.classList.toggle('off', muted);
    this.querySelector('span').textContent = muted ? T.unmute : T.mute;
  });
  var cam = $('btnCam');
  if (cam) cam.addEventListener('click', function () {
    camOff = !camOff;
    if (local) local.getVideoTracks().forEach(function (t) { t.enabled = !camOff; });
    $('tile-me').classList.toggle('cam-off', camOff);
    this.classList.toggle('off', camOff);
    this.querySelector('span').textContent = camOff ? T.camOn : T.camOff;
  });
  $('btnEnd').addEventListener('click', function () {
    this.disabled = true;
    api('leave', {}, true).catch(function () {}).then(function () { endUI(); location.href = root.dataset.back; });
  });

  /* add a person to the running call */
  var panel = $('addPanel'), list = $('addList'), box = $('addSearch'), timer = null;
  function loadUsers() {
    api('users', { q: box.value }).then(function (d) {
      list.innerHTML = '';
      if (!d.users || !d.users.length) { list.innerHTML = '<li class="muted small">' + T.noUsers + '</li>'; return; }
      d.users.forEach(function (u) {
        var li = document.createElement('li');
        var av = u.avatar ? '<img class="avatar" style="width:40px;height:40px" src="' + u.avatar + '" alt="">'
          : '<span class="avatar avatar-letter" style="width:40px;height:40px;font-size:18px">' + u.name.charAt(0).toUpperCase() + '</span>';
        li.innerHTML = av + '<div><strong></strong><small></small></div><button type="button" class="btn btn-primary btn-sm"></button>';
        li.querySelector('strong').textContent = u.name;
        li.querySelector('small').textContent = '@' + u.username;
        var b = li.querySelector('button'); b.textContent = T.invite;
        b.addEventListener('click', function () {
          b.disabled = true;
          api('invite', { user_id: u.id }, true).then(function () { li.remove(); });
        });
        list.appendChild(li);
      });
    });
  }
  $('btnAdd').addEventListener('click', function () { panel.classList.toggle('hidden'); if (!panel.classList.contains('hidden')) { loadUsers(); box.focus(); } });
  $('addClose').addEventListener('click', function () { panel.classList.add('hidden'); });
  box.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(loadUsers, 250); });

  /* ---------- go ---------- */
  getMedia().then(function (stream) {
    local = stream;
    if (stream) {
      var lv = $('localVideo'); lv.srcObject = stream;
      var hasVideo = stream.getVideoTracks().length > 0;
      $('tile-me').classList.toggle('has-video', hasVideo);
    }
    poll();
  });
})();
