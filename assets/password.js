(function () {
  'use strict';

  const form = document.getElementById('pw-form');
  if (!form) return;

  const errorEl = document.getElementById('pw-error');
  const doneEl = document.getElementById('pw-done');

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errorEl.style.display = 'none';
    doneEl.style.display = 'none';

    const next = document.getElementById('new-pw').value;
    if (next !== document.getElementById('new-pw2').value) {
      errorEl.textContent = 'The new passwords do not match.';
      errorEl.style.display = 'block';
      return;
    }

    fetch('../api/student_password.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        student_id: document.getElementById('student-id').value.trim(),
        current: document.getElementById('current-pw').value,
        new: next,
      }).toString(),
    })
      .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Could not change the password');
        form.reset();
        doneEl.style.display = 'block';
      })
      .catch(function (err) {
        errorEl.textContent = err.message;
        errorEl.style.display = 'block';
      });
  });
})();
