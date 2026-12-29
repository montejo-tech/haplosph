// HaplosPH: small progressive enhancements. Every page works without this file.
(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name=csrf]') || {}).content || '';

  // Confirm before destructive submits: <form data-confirm> or <button data-confirm>
  document.addEventListener('click', function (e) {
    var b = e.target.closest('button[data-confirm]');
    if (b && !confirm(b.dataset.confirm)) e.preventDefault();
  });
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.dataset.confirm && !e.submitter?.dataset.confirm && !confirm(f.dataset.confirm)) e.preventDefault();
  });

  // Strip spaces from emails/codes as people type (common sign-up mistake).
  document.querySelectorAll('[data-nospace]').forEach(function (i) {
    i.addEventListener('input', function () { var p = i.selectionStart, v = i.value.replace(/\s+/g, ''); if (v !== i.value) { i.value = v; try { i.setSelectionRange(p - 1, p - 1); } catch (_) {} } });
  });

  // Filters / location select submit on change.
  document.querySelectorAll('form[data-autosubmit] select, form[data-autosubmit] input[type=search]').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });
  document.querySelectorAll('.locbar select').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // Booking form: re-render prices/slots when service, day or area changes (POST without "confirm").
  document.querySelectorAll('form[data-reload-on-change] [data-reload]').forEach(function (el) {
    el.addEventListener('change', function () {
      var f = el.form;
      f.querySelectorAll('input[name=time]').forEach(function (t) { t.checked = false; t.required = false; });
      f.submit();
    });
  });

  // Upload as soon as a file is picked.
  document.querySelectorAll('[data-autoupload]').forEach(function (i) {
    i.addEventListener('change', function () { if (i.files.length) { i.closest('label').querySelector('span').textContent = 'Uploading…'; i.form.submit(); } });
  });

  // "Use my location"
  // Location is optional: the city picker always works. Problems show as a short note under the bar, never a popup.
  document.querySelectorAll('[data-geo]').forEach(function (b) {
    var label = b.textContent;
    function note(msg) {
      var n = b.form.parentNode.querySelector('.geo-note');
      if (!n) { n = document.createElement('p'); n.className = 'hint geo-note'; n.setAttribute('role', 'status'); b.form.after(n); }
      var city = b.form.querySelector('select');
      var picked = city && city.value ? city.options[city.selectedIndex].text : '';
      n.textContent = msg + (picked ? ' We\'ll keep showing technicians near ' + picked + '.' : ' Please pick your city from the list instead.');
    }
    b.addEventListener('click', function () {
      if (!navigator.geolocation || !window.isSecureContext) { note('This browser can\'t share your location on this page.'); return; }
      b.textContent = 'Locating…';
      b.disabled = true;
      navigator.geolocation.getCurrentPosition(function (p) {
        var f = b.form; f.lat.value = p.coords.latitude; f.lng.value = p.coords.longitude; f.submit();
      }, function (err) {
        b.textContent = label;
        b.disabled = false;
        note({
          1: 'Location is blocked for this site. To use it, click the icon at the left of the address bar and allow Location.',
          2: 'Your device couldn\'t find your location. On a computer, check that Windows location is turned on.',
          3: 'Finding your location took too long.'
        }[err.code] || 'Your location couldn\'t be found.');
      }, { timeout: 15000, maximumAge: 600000, enableHighAccuracy: false });
    });
  });

  // Copy buttons
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () { navigator.clipboard.writeText(b.dataset.copy).then(function () { b.textContent = 'Copied!'; }); });
  });

  // Countdowns: <span data-countdown="unix seconds">
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function tick() {
    var now = Date.now() / 1000;
    document.querySelectorAll('[data-countdown]').forEach(function (el) {
      var s = Math.max(0, Math.round(+el.dataset.countdown - now));
      el.textContent = Math.floor(s / 60) + ':' + pad(s % 60);
      if (s === 0 && !el.dataset.done) { el.dataset.done = 1; setTimeout(function () { location.reload(); }, 1500); }
    });
    document.querySelectorAll('[data-timer-start]').forEach(function (el) {
      var s = Math.max(0, Math.round(now - +el.dataset.timerStart));
      el.querySelector('[data-timer]').textContent = Math.floor(s / 60) + ':' + pad(s % 60);
      el.classList.toggle('over', s > +el.dataset.timerMinutes * 60);
    });
  }
  tick(); setInterval(tick, 1000);

  // Beep for new technician requests (browsers allow sound after the first click on the page).
  var audio;
  function beep() {
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      [0, .25, .5].forEach(function (t) {
        var o = audio.createOscillator(), g = audio.createGain();
        o.frequency.value = 880; o.connect(g); g.connect(audio.destination);
        g.gain.setValueAtTime(.25, audio.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, audio.currentTime + t + .2);
        o.start(audio.currentTime + t); o.stop(audio.currentTime + t + .2);
      });
    } catch (_) {}
    if ('vibrate' in navigator) navigator.vibrate([200, 100, 200]);
  }
  document.addEventListener('click', function () { if (!audio) { try { audio = new (window.AudioContext || window.webkitAudioContext)(); } catch (_) {} } }, { once: true });

  // Poll for notifications and new requests.
  var reqBox = document.querySelector('[data-requests]');
  var known = reqBox ? +reqBox.dataset.requests : null;
  function ping() {
    if (document.hidden) return;
    fetch('/api/ping', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      var bell = document.querySelector('.bell');
      if (bell) {
        var dot = bell.querySelector('.dot');
        if (d.unread && !dot) { dot = document.createElement('span'); dot.className = 'dot'; bell.appendChild(dot); }
        if (dot) { if (d.unread) dot.textContent = d.unread; else dot.remove(); }
      }
      if (known !== null && d.requests > known) { beep(); setTimeout(function () { location.reload(); }, 900); }
      if (known !== null) known = d.requests;
      if (d.requests && !reqBox && document.body.classList.contains('area-tech') && !sessionStorage.haplosBeeped) { sessionStorage.haplosBeeped = 1; beep(); }
    }).catch(function () {});
  }
  setInterval(ping, 15000);

  // Pages that should refresh while waiting (pending booking for customers).
  var auto = document.querySelector('[data-refresh]:not([data-requests])');
  if (auto) setTimeout(function () { if (!document.querySelector('input:focus, textarea:focus')) location.reload(); }, +auto.dataset.refresh * 1000);

  // Home rows: the arrow buttons scroll their own row sideways.
  document.querySelectorAll('[data-scroll]').forEach(function (b) {
    b.addEventListener('click', function () {
      var track = b.closest('.hrow') && b.closest('.hrow').querySelector('.hrow-track');
      if (track) track.scrollBy({ left: (+b.dataset.scroll) * track.clientWidth * 0.8, behavior: 'smooth' });
    });
  });

  // Home loading screen: fade it out when the page is ready (shown at least 1.6 s so it does not flash).
  var loader = document.getElementById('loader');
  if (loader) {
    try { sessionStorage.setItem('haplosLoaderSeen', '1'); } catch (_) {}
    var shownAt = Date.now();
    var hideLoader = function () {
      setTimeout(function () { loader.classList.add('is-done'); }, Math.max(0, 1600 - (Date.now() - shownAt)));
    };
    if (document.readyState === 'complete') hideLoader(); else window.addEventListener('load', hideLoader);
    setTimeout(hideLoader, 8000); // never leave it on screen if a resource hangs
  }

  // Sign-up form: show/hide password, strength meter, live hints. The server still checks everything.
  document.querySelectorAll('[data-pw-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = document.getElementById(b.dataset.pwToggle);
      var show = i.type === 'password';
      i.type = show ? 'text' : 'password';
      b.textContent = show ? 'Hide' : 'Show';
      b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });
  var pwMain = document.querySelector('[data-pw-main]');
  var pwConfirm = document.querySelector('[data-pw-confirm]');
  function setField(name, state, msg) {
    var f = document.querySelector('[data-check="' + name + '"]');
    if (!f) return;
    f.classList.toggle('ok', state === 'ok');
    f.classList.toggle('bad', state === 'bad');
    var h = f.querySelector('[data-hint]');
    if (h) h.textContent = msg || '';
  }
  function checkMatch() {
    if (!pwConfirm) return;
    if (!pwConfirm.value) return setField('confirm', '', '');
    setField('confirm', pwConfirm.value === pwMain.value ? 'ok' : 'bad', pwConfirm.value === pwMain.value ? 'Passwords match.' : 'Passwords don\'t match yet.');
  }
  if (pwMain) {
    var meter = document.querySelector('[data-meter]');
    var meterText = document.querySelector('[data-meter-text]');
    var labels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
    pwMain.addEventListener('input', function () {
      var v = pwMain.value, s = 0;
      if (v.length >= 8) s++;
      if (v.length >= 12) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) s++;
      s = v ? Math.max(1, Math.min(4, s)) : 0;
      meter.className = 'pw-meter' + (s ? ' lvl-' + s : '');
      meterText.textContent = v ? labels[s] + (v.length < 8 ? ' · at least 8 characters' : '') : 'Use 8 or more characters.';
      checkMatch();
    });
    pwConfirm.addEventListener('input', checkMatch);
  }
  // Google button: sign-in is not connected yet, so show a short note.
  var googleBtn = document.querySelector('[data-google]');
  if (googleBtn) googleBtn.addEventListener('click', function () {
    var note = document.querySelector('[data-google-note]');
    if (note) note.textContent = 'Google sign-in is coming soon. Please use email and password for now.';
  });

  // Log-in form: live email hint and a loading state on submit.
  var loginEmail = document.getElementById('l-email');
  if (loginEmail) loginEmail.addEventListener('input', function () {
    var v = loginEmail.value.trim(), f = loginEmail.closest('.field'), h = f.querySelector('[data-hint]');
    if (!v) { f.className = 'field'; h.textContent = ''; return; }
    var ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
    f.className = 'field ' + (ok ? 'ok' : 'bad');
    h.textContent = ok ? '' : 'Please enter a valid email.';
  });
  var loginForm = document.querySelector('[data-login-form]');
  if (loginForm) loginForm.addEventListener('submit', function () {
    var b = loginForm.querySelector('[data-login-btn]');
    if (b) { b.disabled = true; b.textContent = 'Logging in…'; }
  });
  var nameInput = document.querySelector('[data-check="name"] input');
  if (nameInput) nameInput.addEventListener('input', function () {
    var n = nameInput.value.trim();
    if (!n) return setField('name', '', '');
    setField('name', n.length >= 3 && /\s/.test(n) ? 'ok' : 'bad', n.length >= 3 && /\s/.test(n) ? 'Looks good.' : 'Please enter your first and last name.');
  });
  var emailInput = document.querySelector('[data-check="email"] input');
  if (emailInput) emailInput.addEventListener('input', function () {
    var e = emailInput.value.trim();
    if (!e) return setField('email', '', '');
    var ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e);
    setField('email', ok ? 'ok' : 'bad', ok ? 'Looks good.' : 'Please enter a valid email, like name@example.com.');
  });
  var phoneInput = document.querySelector('[data-check="phone"] input');
  if (phoneInput) phoneInput.addEventListener('input', function () {
    var d = phoneInput.value.replace(/\D/g, '').replace(/^0/, '');
    if (!d) return setField('phone', '', '');
    var ok = /^9\d{9}$/.test(d);
    setField('phone', ok ? 'ok' : 'bad', ok ? 'Looks good.' : 'Enter the 10 digits after +63, starting with 9.');
  });
  var birthInput = document.querySelector('[data-check="birthday"] input');
  if (birthInput) birthInput.addEventListener('input', function () {
    if (!birthInput.value) return setField('birthday', '', '');
    var b = new Date(birthInput.value), limit = new Date();
    limit.setFullYear(limit.getFullYear() - 18);
    var ok = b <= limit;
    setField('birthday', ok ? 'ok' : 'bad', ok ? '' : 'You must be at least 18 years old.');
  });

  // Booking chat
  var chat = document.querySelector('[data-chat]');
  if (chat) {
    var log = chat.querySelector('.chat-log'), form = chat.querySelector('form'), url = '/booking/' + chat.dataset.chat + '/messages', last = -1;
    function draw(list) {
      if (!list.length) { log.innerHTML = '<p class="muted small">No messages yet. Say hi!</p>'; last = 0; return; }
      if (list[list.length - 1].id === last) return;
      last = list[list.length - 1].id;
      log.innerHTML = '';
      list.forEach(function (m) {
        var d = document.createElement('div'); d.className = 'msg' + (m.mine ? ' mine' : '');
        var b = document.createElement('b'); b.textContent = m.mine ? 'You' : m.who;
        var s = document.createElement('small'); s.textContent = m.at;
        d.appendChild(b); d.appendChild(document.createTextNode(m.body)); d.appendChild(s);
        log.appendChild(d);
      });
      log.scrollTop = log.scrollHeight;
    }
    function load() { fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) { if (d.messages) draw(d.messages); }).catch(function () {}); }
    load(); setInterval(function () { if (!document.hidden) load(); }, 5000);
    if (form) form.addEventListener('submit', function (e) {
      e.preventDefault();
      var input = form.body, fd = new FormData(form);
      if (!input.value.trim()) return;
      fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': csrf } })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (d.error) { alert(d.error); return; } input.value = ''; draw(d.messages); });
    });
  }
})();
