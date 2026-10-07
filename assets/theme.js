(function () {
  'use strict';

  const picker = document.querySelector('.theme-picker');
  if (!picker) return;
  const status = picker.querySelector('.theme-status');
  const dots = picker.querySelectorAll('.theme-dot');

  function apply(key) {
    if (key === 'indigo') document.documentElement.removeAttribute('data-theme');
    else document.documentElement.setAttribute('data-theme', key);
    dots.forEach(function (d) { d.classList.toggle('active', d.dataset.key === key); });
  }

  dots.forEach(function (dot) {
    dot.addEventListener('click', function () {
      const previous = picker.querySelector('.theme-dot.active');
      const key = dot.dataset.key;
      apply(key);
      status.textContent = '';
      fetch(picker.dataset.endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ theme: key }),
      })
        .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.data.error || 'Could not save');
          status.textContent = 'Saved';
          setTimeout(function () { status.textContent = ''; }, 1500);
        })
        .catch(function (err) {
          if (previous) apply(previous.dataset.key);
          status.textContent = err.message;
        });
    });
  });
})();
