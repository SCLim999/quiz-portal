(function () {
  'use strict';

  const form = document.getElementById('join-form');
  if (!form) return;

  const $ = function (id) { return document.getElementById(id); };
  const pinInput = $('pin');
  const idRow = $('id-row');
  const idInput = $('student-id');
  const pwInput = $('student-pw');
  const newRow = $('newpw-row');
  const newPw = $('new-pw');
  const newPw2 = $('new-pw2');
  const nickRow = $('nick-row');
  const nickInput = $('nickname');
  const errorEl = $('join-error');
  const noticeEl = $('join-notice');
  const btn = $('join-btn');

  let requireId = false;
  let kind = 'game'; // 'test' when the code belongs to a test
  let googleClientId = null; // set when the test needs a Google sign-in
  let googleScript = null;
  let mustChange = false;
  let lastChecked = '';

  // Guests choose an avatar here; logged-in students keep the one saved on their account (change it in the lobby).
  let avatar = window.QuizAvatars ? QuizAvatars.random() : '';
  if (window.QuizAvatars) QuizAvatars.picker($('avatar-picker'), avatar, function (key) { avatar = key; });

  function showError(message) {
    errorEl.textContent = message;
    errorEl.style.display = 'block';
  }

  function post(url, params) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(params).toString(),
    }).then(function (r) {
      return r.json().then(function (data) { return { ok: r.ok, data: data }; });
    });
  }

  function join() {
    return post(kind === 'test' ? '../api/test_join.php' : '../api/player_join.php', {
      pin: pinInput.value.trim(),
      nickname: nickInput.value.trim(),
      student_id: idInput.value.trim(),
      password: pwInput.value,
      avatar: requireId || kind === 'test' ? '' : avatar,
    });
  }

  // Tests that use Google sign-in: no name or password boxes, just Google's button.
  function showGoogle(info) {
    googleClientId = info.google_client_id;
    $('google-row').style.display = '';
    $('google-hint').textContent = info.allowed_domain
      ? 'Sign in with your @' + info.allowed_domain + ' Google account to start the test.'
      : 'Sign in with your Google account to start the test.';
    idRow.style.display = 'none';
    nickRow.style.display = 'none';
    $('avatar-row').style.display = 'none';
    idInput.required = false;
    pwInput.required = false;
    nickInput.required = false;
    btn.style.display = 'none';
    $('nick-label').textContent = 'Your full name';
    $('join-title').textContent = 'Take a test';
    loadGoogle();
  }

  // A live game that asks for a student login: Google sign-in is offered next to the student ID and password.
  function showGoogleAlongside(info) {
    googleClientId = info.google_client_id;
    $('google-row').style.display = '';
    $('google-hint').textContent = 'Or sign in with your school Google account (your Google email must be on your teacher\'s class list).';
    loadGoogle();
  }

  function loadGoogle() {
    if (window.google && google.accounts && google.accounts.id) { renderGoogle(); return; }
    if (googleScript) return;
    googleScript = document.createElement('script');
    googleScript.src = 'https://accounts.google.com/gsi/client';
    googleScript.async = true;
    googleScript.onload = renderGoogle;
    googleScript.onerror = function () { showError('Google sign-in could not load. Check your connection and try again.'); };
    document.head.appendChild(googleScript);
  }

  function renderGoogle() {
    if (!window.google || !google.accounts || !google.accounts.id) {
      showError('Google sign-in could not load. Check your connection and try again.');
      return;
    }
    const holder = $('google-btn');
    holder.innerHTML = '';
    google.accounts.id.initialize({ client_id: googleClientId, callback: onGoogleCredential });
    google.accounts.id.renderButton(holder, { theme: 'outline', size: 'large', text: 'signin_with', shape: 'rectangular', width: Math.min(300, holder.clientWidth || 300) });
  }

  function onGoogleCredential(response) {
    errorEl.style.display = 'none';
    const isTest = kind === 'test';
    post(isTest ? '../api/test_join.php' : '../api/player_join.php', { pin: pinInput.value.trim(), credential: response.credential })
      .then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Could not sign you in.');
        window.location.href = isTest ? '../test/take.php' : 'play.php';
      })
      .catch(function (err) { showError(err.message); });
  }

  function hideGoogle() {
    googleClientId = null;
    $('google-row').style.display = 'none';
    btn.style.display = '';
  }

  function applyMode(need) {
    requireId = need;
    const isTest = kind === 'test';
    $('nick-label').textContent = isTest ? 'Your full name' : 'Nickname';
    $('join-title').textContent = isTest ? 'Take a test' : 'Join a game';
    btn.textContent = isTest ? 'Start the test' : 'Enter';
    idRow.style.display = need ? '' : 'none';
    nickRow.style.display = need ? 'none' : '';
    $('avatar-row').style.display = need || isTest ? 'none' : '';
    idInput.required = need;
    pwInput.required = need;
    nickInput.required = !need;
    if (!need) resetPasswordStep();
  }

  function resetPasswordStep() {
    mustChange = false;
    newRow.style.display = 'none';
    noticeEl.style.display = 'none';
    newPw.required = false;
    newPw2.required = false;
  }

  function askForNewPassword() {
    mustChange = true;
    newRow.style.display = '';
    newPw.required = true;
    newPw2.required = true;
    noticeEl.textContent = 'First login: choose your own password to continue.';
    noticeEl.style.display = 'block';
    newPw.focus();
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errorEl.style.display = 'none';

    let request;
    if (requireId && mustChange) {
      if (newPw.value !== newPw2.value) {
        showError('The new passwords do not match.');
        return;
      }
      request = post('../api/student_password.php', {
        student_id: idInput.value.trim(),
        current: pwInput.value,
        new: newPw.value,
      }).then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Could not change the password');
        pwInput.value = newPw.value;
        resetPasswordStep();
        return join();
      });
    } else {
      request = join();
    }

    btn.disabled = true;
    request
      .then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Could not join game');
        if (res.data.must_change) {
          askForNewPassword();
          return;
        }
        window.location.href = kind === 'test' ? '../test/take.php' : 'play.php';
      })
      .catch(function (err) { showError(err.message); })
      .then(function () { btn.disabled = false; });
  });

  // Once a full code is typed, ask the server whether that game needs a student login.
  // Open game: guests join with a nickname; a link lets students with an account log in instead.
  function removeLoginToggle() {
    const old = $('login-toggle-row');
    if (old) old.remove();
  }

  function setupLoginToggle(info) {
    removeLoginToggle();
    const row = document.createElement('p');
    row.id = 'login-toggle-row';
    row.className = 'link-row';
    row.style.margin = '12px 0 0';
    const link = document.createElement('a');
    link.href = '#';
    row.appendChild(link);
    btn.parentNode.insertBefore(row, btn.nextSibling);

    let loggingIn = false;
    function paint() {
      link.textContent = loggingIn ? 'Join as a guest with a nickname instead' : 'Have a student account? Log in instead';
    }
    link.addEventListener('click', function (e) {
      e.preventDefault();
      loggingIn = !loggingIn;
      errorEl.style.display = 'none';
      if (loggingIn) {
        applyMode(true);
        if (info.google_client_id) showGoogleAlongside(info);
        idInput.focus();
      } else {
        hideGoogle();
        applyMode(false);
        nickInput.focus();
      }
      paint();
    });
    paint();
  }

  function checkGame() {
    const pin = pinInput.value.replace(/\D/g, '');
    if (pin.length !== 6 || pin === lastChecked) return;
    lastChecked = pin;
    errorEl.style.display = 'none';
    // join.js and play/index.php are uploaded together; if only one is new, say so instead of misbehaving.
    if (!$('google-row') || !$('nick-label') || !$('join-title')) {
      showError('This join page is out of date on the server. Please tell your teacher to upload play/index.php.');
      return;
    }
    resetPasswordStep();
    removeLoginToggle();
    fetch('../api/game_info.php?pin=' + encodeURIComponent(pin))
      .then(function (r) { return r.json(); })
      .then(function (info) {
        if (info && info.error) { hideGoogle(); showError(info.error); return; }
        kind = info && info.kind === 'test' ? 'test' : 'game';
        if (kind === 'test' && info.login === 'google') {
          showGoogle(info);
          return;
        }
        hideGoogle();
        const need = !!(info && info.require_id);
        applyMode(need);
        if (kind === 'game' && need && info.google_client_id) showGoogleAlongside(info);
        if (kind === 'game' && !need && info.login_optional) setupLoginToggle(info);
        if (document.activeElement !== pinInput) (need ? idInput : nickInput).focus();
      })
      .catch(function () { /* the join request will report any problem */ });
  }
  pinInput.addEventListener('input', checkGame);
  checkGame();
})();
