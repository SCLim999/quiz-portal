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
  function checkGame() {
    const pin = pinInput.value.replace(/\D/g, '');
    if (pin.length !== 6 || pin === lastChecked) return;
    lastChecked = pin;
    resetPasswordStep();
    fetch('../api/game_info.php?pin=' + encodeURIComponent(pin))
      .then(function (r) { return r.json(); })
      .then(function (info) {
        kind = info && info.kind === 'test' ? 'test' : 'game';
        const need = !!(info && info.require_id);
        applyMode(need);
        if (document.activeElement !== pinInput) (need ? idInput : nickInput).focus();
      })
      .catch(function () { /* the join request will report any problem */ });
  }
  pinInput.addEventListener('input', checkGame);
  checkGame();
})();
