(function () {
  'use strict';

  const form = document.getElementById('test-form');
  if (!form) return;

  const attempt = form.dataset.attempt;
  const total = parseInt(form.dataset.total, 10) || 0;
  const progress = document.getElementById('tb-progress');
  const errorEl = document.getElementById('tb-error');
  const submitBtn = document.getElementById('submit-btn');
  const KEY = 'qp_test_draft_' + attempt;
  let submitting = false;
  let finished = false;

  function collect() {
    const answers = {};
    form.querySelectorAll('.tq').forEach(function (box) {
      const picked = Array.prototype.map.call(box.querySelectorAll('input:checked'), function (i) { return i.value; }).sort().join('');
      if (picked) answers[box.dataset.qid] = picked;
    });
    return answers;
  }

  function refresh() {
    const answers = collect();
    const n = Object.keys(answers).length;
    progress.textContent = n + ' of ' + total + ' answered';
    form.querySelectorAll('.tq').forEach(function (box) {
      box.classList.toggle('done', !!answers[box.dataset.qid]);
    });
    try { localStorage.setItem(KEY, JSON.stringify(answers)); } catch (e) { /* drafts are optional */ }
    return n;
  }

  // Bring back what was ticked if the page was refreshed or closed by accident.
  try {
    const saved = JSON.parse(localStorage.getItem(KEY) || '{}');
    form.querySelectorAll('.tq').forEach(function (box) {
      const letters = saved[box.dataset.qid] || '';
      box.querySelectorAll('input').forEach(function (i) { i.checked = letters.indexOf(i.value) !== -1; });
    });
  } catch (e) { /* ignore */ }
  refresh();

  form.addEventListener('change', refresh);

  window.addEventListener('beforeunload', function (e) {
    if (!finished && Object.keys(collect()).length > 0) { e.preventDefault(); e.returnValue = ''; }
  });

  submitBtn.addEventListener('click', function () {
    if (submitting) return;
    errorEl.style.display = 'none';
    const answers = collect();
    const left = total - Object.keys(answers).length;
    const message = left > 0
      ? 'You have not answered ' + left + ' question' + (left === 1 ? '' : 's') + '. Submit anyway? Unanswered questions score 0.'
      : 'Submit your test now? You cannot change your answers afterwards.';
    if (!window.confirm(message)) return;

    submitting = true;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Marking…';
    fetch('../api/test_submit.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ answers: answers }),
    })
      .then(function (r) {
        return r.text().then(function (text) {
          let data;
          try { data = JSON.parse(text); } catch (e) {
            // The server sent a web page instead of an answer: the submit file is missing or crashed there.
            throw new Error('The server could not process your submission (error ' + r.status + '). Your answers are kept in this browser. Please tell your teacher.');
          }
          return { ok: r.ok, data: data };
        });
      })
      .then(function (res) {
        if (!res.ok) throw new Error(res.data.error || 'Could not submit your test.');
        finished = true;
        try { localStorage.removeItem(KEY); } catch (e) { /* ignore */ }
        window.location.reload();
      })
      .catch(function (err) {
        errorEl.textContent = err.message === 'Failed to fetch' ? 'Connection problem. Your answers are kept, please try again.' : err.message;
        errorEl.style.display = 'inline';
        submitBtn.disabled = false;
        submitBtn.textContent = 'Submit test';
        submitting = false;
      });
  });
})();
