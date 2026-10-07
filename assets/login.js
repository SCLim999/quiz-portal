(function () {
  'use strict';

  const holder = document.getElementById('google-btn');
  if (!holder) return;
  const errorEl = document.getElementById('google-error');

  function showError(message) {
    errorEl.textContent = message;
    errorEl.style.display = 'block';
  }

  function onCredential(response) {
    errorEl.style.display = 'none';
    fetch('../api/google_login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ credential: response.credential }),
    })
      .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Google sign-in failed');
        window.location.href = 'dashboard.php';
      })
      .catch(function (err) { showError(err.message); });
  }

  // Called by Google's script once it has loaded.
  window.initGoogleSignIn = function () {
    if (!window.google || !google.accounts || !google.accounts.id) {
      showError('Google sign-in could not load. Check your connection, or use your username and password.');
      return;
    }
    google.accounts.id.initialize({ client_id: holder.dataset.clientId, callback: onCredential });
    google.accounts.id.renderButton(holder, {
      theme: 'outline',
      size: 'large',
      text: 'signin_with',
      shape: 'rectangular',
      width: Math.min(336, holder.clientWidth || 336),
    });
  };
})();
