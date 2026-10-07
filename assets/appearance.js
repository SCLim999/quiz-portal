(function () {
  'use strict';

  const status = document.getElementById('bg-status');

  function showError(message) {
    status.textContent = message;
    status.style.display = 'block';
  }

  function postJson(url, body) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    }).then(function (r) {
      return r.json().then(function (data) {
        if (!r.ok) throw new Error(data.error || 'Request failed');
        return data;
      });
    });
  }

  function choose(card) {
    status.style.display = 'none';
    postJson('../api/background_set.php', { bg: card.dataset.bg, image: card.dataset.image || '' })
      .then(function () { window.location.reload(); })
      .catch(function (err) { showError(err.message); });
  }

  document.querySelectorAll('.bg-card[data-bg]').forEach(function (card) {
    card.addEventListener('click', function (e) {
      if (e.target.closest('.bg-delete')) return;
      choose(card);
    });
    card.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(card); }
    });
  });

  document.querySelectorAll('.bg-delete').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      if (!window.confirm('Delete this picture?')) return;
      postJson('../api/background_delete.php', { image: btn.dataset.image })
        .then(function () { window.location.reload(); })
        .catch(function (err) { showError(err.message); });
    });
  });

  const file = document.getElementById('bg-file');
  if (file) {
    file.addEventListener('change', function () {
      if (!file.files[0]) return;
      const form = new FormData();
      form.append('image', file.files[0]);
      status.style.display = 'none';
      fetch('../api/background_upload.php', { method: 'POST', body: form })
        .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d.error || 'Upload failed'); return d; }); })
        .then(function () { window.location.reload(); })
        .catch(function (err) { showError(err.message); file.value = ''; });
    });
  }
})();
