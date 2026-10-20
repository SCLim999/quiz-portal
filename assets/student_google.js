/* "Sign in with Google" for students on the main page and on "My results".
   The button sits in #student-google; data-api is the sign-in endpoint and data-redirect where to go afterwards. */
(function () {
  'use strict';

  const holder = document.getElementById('student-google');
  if (!holder) return;
  const errorEl = document.getElementById('student-google-error');

  function showError(message) {
    errorEl.textContent = message;
    errorEl.style.display = 'block';
  }

  function onCredential(response) {
    errorEl.style.display = 'none';
    fetch(holder.dataset.api, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'credential=' + encodeURIComponent(response.credential),
    })
      .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Could not sign you in.');
        window.location.href = holder.dataset.redirect;
      })
      .catch(function (err) { showError(err.message); });
  }

  function render() {
    if (!window.google || !google.accounts || !google.accounts.id) {
      showError('Google sign-in could not load. Check your connection, or use your student ID.');
      return;
    }
    google.accounts.id.initialize({ client_id: holder.dataset.clientId, callback: onCredential });
    google.accounts.id.renderButton(holder, { theme: 'outline', size: 'large', text: 'signin_with', shape: 'rectangular', width: Math.min(300, holder.clientWidth || 300) });
  }

  const script = document.createElement('script');
  script.src = 'https://accounts.google.com/gsi/client';
  script.async = true;
  script.onload = render;
  script.onerror = function () { showError('Google sign-in could not load. Check your connection, or use your student ID.'); };
  document.head.appendChild(script);
})();
