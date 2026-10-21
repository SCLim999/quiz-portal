(function () {
  'use strict';

  const form = document.getElementById('test-form');
  if (!form) return;

  const attempt = form.dataset.attempt;
  const total = parseInt(form.dataset.total, 10) || 0;
  const progress = document.getElementById('tb-progress');
  const errorEl = document.getElementById('tb-error');
  const submitBtn = document.getElementById('submit-btn');
  const timerBox = document.getElementById('tb-timer');
  const leaveAction = parseInt(form.dataset.leaveAction, 10) || 0; // 0 off, 1 warn once then submit, 2 submit at once
  let leaveCount = parseInt(form.dataset.leaveCount, 10) || 0;
  let watchPaused = false;
  let away = false;
  let awaySince = 0;
  let unloading = false;
  const timeEl = document.getElementById('tb-time');
  const KEY = 'qp_test_draft_' + attempt;
  let submitting = false;
  let finished = false;
  let deadline = null; // performance.now() value when the time runs out (null = no limit)

  function collect() {
    const answers = {};
    form.querySelectorAll('.tq').forEach(function (box) {
      const picked = Array.prototype.map.call(box.querySelectorAll('input:checked'), function (i) { return i.value; }).sort().join('');
      if (picked) answers[box.dataset.qid] = picked;
    });
    return answers;
  }

  // ── progress saved on the server, so a timed test can still be marked if this browser closes ──
  let saveTimer = null;
  function saveNow() {
    clearTimeout(saveTimer);
    saveTimer = null;
    if (finished) return;
    fetch('../api/test_save.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ answers: collect() }),
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        // the server's clock is the authority: follow it if the page's countdown has drifted or the teacher changed the limit
        if (data && typeof data.seconds_left === 'number') setSecondsLeft(data.seconds_left);
        if (data && data.timed_out) timeIsUp();
      })
      .catch(function () { /* the next save will try again */ });
  }
  function scheduleSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(saveNow, 1200);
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

  // Bring back what was ticked: this browser's copy if it has one, otherwise the copy saved on the server (another device).
  let saved = null;
  try { saved = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { saved = null; }
  if (!saved || typeof saved !== 'object') {
    try { saved = JSON.parse(form.dataset.draft || 'null'); } catch (e) { saved = null; }
  }
  if (saved && typeof saved === 'object') {
    form.querySelectorAll('.tq').forEach(function (box) {
      const letters = saved[box.dataset.qid] || '';
      box.querySelectorAll('input').forEach(function (i) { i.checked = letters.indexOf(i.value) !== -1; });
    });
  }
  refresh();

  form.addEventListener('change', function () { refresh(); scheduleSave(); });
  setInterval(saveNow, 20000);

  window.addEventListener('beforeunload', function (e) {
    if (!finished && Object.keys(collect()).length > 0) { e.preventDefault(); e.returnValue = ''; }
  });

  // ── the countdown ──
  function setSecondsLeft(seconds) {
    deadline = performance.now() + seconds * 1000;
    tick();
  }

  function tick() {
    if (deadline === null || !timerBox) return;
    const left = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
    const h = Math.floor(left / 3600), m = Math.floor((left % 3600) / 60), s = left % 60;
    timeEl.textContent = (h > 0 ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
    timerBox.classList.toggle('warn', left <= 300 && left > 60);
    timerBox.classList.toggle('danger', left <= 60);
    if (left === 0 && !finished && !submitting) timeIsUp();
  }

  function timeIsUp() {
    if (finished || submitting) return;
    form.querySelectorAll('input').forEach(function (i) { i.disabled = true; });
    errorEl.textContent = 'Time is up. Submitting your answers…';
    errorEl.style.display = 'inline';
    submit(true);
  }

  const initialSeconds = parseInt(form.dataset.secondsLeft, 10);
  if (timerBox && !isNaN(initialSeconds)) {
    setSecondsLeft(initialSeconds);
    setInterval(tick, 500);
  }

  // ── submitting ──
  function submit(auto, reason) {
    if (submitting) return;
    errorEl.style.display = 'none';
    const answers = collect();
    if (!auto && !reason) {
      const left = total - Object.keys(answers).length;
      const message = left > 0
        ? 'You have not answered ' + left + ' question' + (left === 1 ? '' : 's') + '. Submit anyway? Unanswered questions score 0.'
        : 'Submit your test now? You cannot change your answers afterwards.';
      watchPaused = true; // the browser's own dialog takes focus for a moment: that is not the student leaving
      const proceed = window.confirm(message);
      setTimeout(function () { watchPaused = false; }, 700);
      if (!proceed) return;
    }

    submitting = true;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Marking…';
    fetch('../api/test_submit.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ answers: answers, auto: !!auto && !reason, reason: reason || '' }),
      keepalive: true,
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
        if (res.data && res.data.extended) {
          // the teacher gave more time while this page was counting down: carry on
          form.querySelectorAll('input').forEach(function (i) { i.disabled = false; });
          setSecondsLeft(res.data.seconds_left);
          submitting = false;
          submitBtn.disabled = false;
          submitBtn.textContent = 'Submit test';
          errorEl.style.display = 'none';
          return;
        }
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
        if (auto || reason) setTimeout(function () { submit(true, reason); }, 4000); // time is up or the student left: keep trying until the server has the answers
      });
  }

  // ── cheating controls (only when the teacher turned them on for this test) ──
  function report(kind, detail) {
    return fetch('../api/test_event.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ kind: kind, detail: detail || '' }),
      keepalive: true,
    }).then(function (r) { return r.json(); }).catch(function () { return null; });
  }

  let toastTimer = null;
  function toast(message) {
    let box = document.getElementById('guard-toast');
    if (!box) {
      box = document.createElement('div');
      box.id = 'guard-toast';
      box.className = 'guard-toast';
      document.body.appendChild(box);
    }
    box.textContent = message;
    box.style.display = '';
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.style.display = 'none'; }, 3500);
  }

  function showWarning(seconds) {
    const overlay = document.createElement('div');
    overlay.className = 'guard-overlay';
    overlay.innerHTML =
      '<div class="guard-box" role="alertdialog" aria-modal="true"><h2>You left the test window</h2>' +
      '<p>You were away for ' + seconds + ' second' + (seconds === 1 ? '' : 's') + '. This is your <strong>one warning</strong>: if you leave this window again, your test is submitted automatically.</p>' +
      '<button type="button" class="btn" id="guard-ok">I understand, continue the test</button></div>';
    document.body.appendChild(overlay);
    const ok = document.getElementById('guard-ok');
    ok.addEventListener('click', function () { overlay.remove(); });
    ok.focus();
  }

  function leftWindow() {
    if (leaveAction === 0 || finished || submitting || watchPaused || unloading || away) return;
    away = true;
    awaySince = Date.now();
    leaveCount++;
    if (leaveAction === 2 || leaveCount >= 2) {
      report('left', 'test submitted automatically');
      submit(true, 'left');
    } else {
      report('left', 'warning given');
    }
  }

  function cameBack() {
    if (!away) return;
    away = false;
    if (finished || submitting) return;
    const seconds = Math.round((Date.now() - awaySince) / 1000);
    report('back', seconds + ' s away');
    if (leaveAction === 1 && leaveCount === 1) showWarning(seconds);
  }

  if (leaveAction > 0) {
    document.addEventListener('visibilitychange', function () { if (document.hidden) leftWindow(); else cameBack(); });
    // Alt+Tab, clicking another window or monitor, or the browser's address bar takes focus without hiding the page
    window.addEventListener('blur', function () {
      setTimeout(function () { if (!document.hasFocus()) leftWindow(); }, 400);
    });
    window.addEventListener('focus', cameBack);
    // a refresh or closing the page is not "switching away": it is handled by the unsaved-answers prompt instead
    window.addEventListener('beforeunload', function () { unloading = true; setTimeout(function () { unloading = false; }, 1500); });

    const last = {};
    function blocked(kind, detail, message) {
      const now = Date.now();
      if (!last[kind] || now - last[kind] > 3000) { last[kind] = now; report(kind, detail); }
      toast(message);
    }
    ['copy', 'cut', 'paste'].forEach(function (type) {
      document.addEventListener(type, function (e) { e.preventDefault(); blocked(type, '', 'Copying and pasting are switched off during this test.'); });
    });
    document.addEventListener('contextmenu', function (e) { e.preventDefault(); blocked('menu', '', 'Right-click is switched off during this test.'); });
    window.addEventListener('beforeprint', function () { blocked('print', '', 'Printing is not allowed during this test.'); });
    document.addEventListener('keydown', function (e) {
      const k = (e.key || '').toLowerCase();
      const ctrl = e.ctrlKey || e.metaKey;
      const isBlocked = (ctrl && ['c', 'v', 'x', 'a', 'p', 's', 'u'].indexOf(k) !== -1) || e.key === 'F12' || e.key === 'PrintScreen' ||
        (ctrl && e.shiftKey && ['i', 'j', 'c'].indexOf(k) !== -1);
      if (!isBlocked) return;
      e.preventDefault();
      blocked(ctrl && k === 'p' ? 'print' : 'key', (ctrl ? 'Ctrl+' : '') + (e.shiftKey ? 'Shift+' : '') + (e.key || ''), 'That key is switched off during this test.');
    });
  }

  submitBtn.addEventListener('click', function () { submit(false); });
})();
