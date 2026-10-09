(function () {
  'use strict';

  const form = document.getElementById('me-form');
  if (!form) return;

  const $ = function (id) { return document.getElementById(id); };
  const errorEl = $('me-error');
  const noticeEl = $('me-notice');
  const newRow = $('me-newpw-row');
  let mustChange = false;

  function showError(message) {
    errorEl.textContent = message;
    errorEl.style.display = 'block';
  }

  function post(url, params) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(params).toString(),
    }).then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); });
  }

  function login() {
    return post('../api/student_login.php', { student_id: $('me-id').value.trim(), password: $('me-pw').value });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errorEl.style.display = 'none';

    let request;
    if (mustChange) {
      if ($('me-new').value !== $('me-new2').value) { showError('The new passwords do not match.'); return; }
      request = post('../api/student_password.php', { student_id: $('me-id').value.trim(), current: $('me-pw').value, new: $('me-new').value })
        .then(function (res) {
          if (!res.ok) throw new Error(res.data.error || 'Could not change the password');
          $('me-pw').value = $('me-new').value;
          return login();
        });
    } else {
      request = login();
    }

    request
      .then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Could not log in');
        if (res.data.must_change) {
          mustChange = true;
          newRow.style.display = '';
          $('me-new').required = true;
          $('me-new2').required = true;
          noticeEl.textContent = 'First login: choose your own password to continue.';
          noticeEl.style.display = 'block';
          $('me-new').focus();
          return;
        }
        window.location.reload();
      })
      .catch(function (err) { showError(err.message); });
  });
})();

// Dashboard: change my avatar.
(function () {
  'use strict';

  const box = document.getElementById('me-avatar-picker');
  if (!box || !window.QuizAvatars) return;
  const status = document.getElementById('me-avatar-status');
  const big = document.getElementById('me-avatar');

  window.QuizAvatars.picker(box, box.dataset.current, function (key) {
    status.textContent = 'Saving…';
    fetch('../api/student_avatar.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'avatar=' + encodeURIComponent(key),
    })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d.error || 'Could not save'); return d; }); })
      .then(function () {
        big.dataset.avatar = key;
        window.QuizAvatars.hydrate(document);
        status.textContent = 'Saved. You will use this avatar in your next games.';
      })
      .catch(function (err) { status.textContent = err.message; });
  });
})();
