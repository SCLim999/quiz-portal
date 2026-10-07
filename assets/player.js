(function () {
  'use strict';

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  // ── Join form (play/index.php) ──
  const joinForm = document.getElementById('join-form');
  if (joinForm) {
    joinForm.addEventListener('submit', function (e) {
      e.preventDefault();
      const errorEl = document.getElementById('join-error');
      errorEl.style.display = 'none';

      const pin = document.getElementById('pin').value.trim();
      const nickname = document.getElementById('nickname').value.trim();
      const studentId = document.getElementById('student-id').value.trim();

      fetch('../api/player_join.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'pin=' + encodeURIComponent(pin) + '&nickname=' + encodeURIComponent(nickname) + '&student_id=' + encodeURIComponent(studentId),
      })
        .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.data.error || 'Could not join game');
          window.location.href = 'play.php';
        })
        .catch(function (err) {
          errorEl.textContent = err.message;
          errorEl.style.display = 'block';
        });
    });

    // Ask the server whether this game needs a student ID once a full code is typed.
    const pinInput = document.getElementById('pin');
    const idRow = document.getElementById('id-row');
    const nameLabel = document.getElementById('nickname-label');
    const idInput = document.getElementById('student-id');
    let lastChecked = '';

    function checkGame() {
      const pin = pinInput.value.replace(/\D/g, '');
      if (pin.length !== 6 || pin === lastChecked) return;
      lastChecked = pin;
      fetch('../api/game_info.php?pin=' + encodeURIComponent(pin))
        .then(function (r) { return r.json(); })
        .then(function (info) {
          const need = !!(info && info.require_id);
          idRow.style.display = need ? '' : 'none';
          idInput.required = need;
          nameLabel.textContent = need ? 'Your name' : 'Nickname';
          if (need && document.activeElement !== pinInput) idInput.focus();
        })
        .catch(function () { /* the join request will report any problem */ });
    }
    pinInput.addEventListener('input', checkGame);
    checkGame();
  }

  // ── Live game screen (play/play.php) ──
  const app = document.getElementById('app');
  if (!app) return;
  const gameId = app.dataset.gameId;

  const OPTION_LABELS = { a: '▲', b: '◆', c: '●', d: '■' };
  let answeredForQuestionId = null;
  let lockedIn = false;

  function render(state) {
    let html = '';
    const me = state.me || {};

    if (state.error || !state.status) {
      app.innerHTML =
        '<div class="big-result wrong">Game not available</div>' +
        '<p class="status-msg">' + escapeHtml(state.error || 'Something went wrong.') + '</p>' +
        '<a href="leave.php" class="btn">Join another game</a>';
      return;
    }

    if (state.status === 'lobby') {
      html =
        '<div class="pin-display"><div class="label">You\'re in!</div><div class="pin-code" style="font-size:1.8rem;">' + escapeHtml(me.nickname || '') + '</div></div>' +
        '<p class="status-msg">Waiting for the host to start the game…</p>';
    } else if (state.status === 'question' && state.question) {
      const q = state.question;
      if (answeredForQuestionId !== q.id) {
        answeredForQuestionId = q.id;
        lockedIn = !!state.my_answer;
      }
      const pct = Math.max(0, Math.min(100, (q.remaining_seconds / q.time_limit_seconds) * 100));

      if (!lockedIn && q.remaining_seconds <= 0) {
        html =
          '<div class="big-result wrong">Time\'s up!</div>' +
          '<p class="status-msg">Waiting for the results…</p>';
      } else if (lockedIn) {
        html =
          '<div class="question-text">Answer locked in!</div>' +
          '<div class="timer-bar-wrap"><div class="timer-bar" style="width:' + pct + '%"></div></div>' +
          '<p class="status-msg">Waiting for the other players…</p>';
      } else {
        html =
          '<div class="timer-bar-wrap"><div class="timer-bar" style="width:' + pct + '%"></div></div>' +
          '<div class="answer-grid">' +
          ['a', 'b', 'c', 'd'].map(function (letter) {
            return '<button type="button" class="answer-btn opt-' + letter + '" data-option="' + letter + '"><span class="shape">' + OPTION_LABELS[letter] + '</span></button>';
          }).join('') +
          '</div>';
      }
    } else if (state.status === 'reveal' && state.question) {
      const mine = state.my_answer;
      if (mine) {
        html =
          '<div class="big-result ' + (mine.is_correct ? 'correct' : 'wrong') + '">' + (mine.is_correct ? 'Correct!' : 'Incorrect') + '</div>' +
          '<div class="points-gained">+' + mine.points_awarded + ' points</div>' +
          '<div class="points-gained" style="margin-top:10px;">Total score: ' + (me.score || 0) + '</div>';
      } else {
        html =
          '<div class="big-result wrong">Time\'s up!</div>' +
          '<div class="points-gained">You didn\'t answer in time.</div>';
      }
    } else if (state.status === 'leaderboard') {
      const players = state.players || [];
      const myRank = players.findIndex(function (p) { return p.id === me.id; });
      html =
        '<h1>Leaderboard</h1>' +
        '<div class="points-gained">Your rank: #' + (myRank >= 0 ? myRank + 1 : '-') + ' &middot; ' + (me.score || 0) + ' pts</div>' +
        '<ul class="leaderboard-list">' +
        players.slice(0, 5).map(function (p, i) {
          return '<li><span><span class="rank">#' + (i + 1) + '</span>' + escapeHtml(p.nickname) + '</span><span>' + p.score + '</span></li>';
        }).join('') +
        '</ul>' +
        '<p class="status-msg">Waiting for the next question…</p>';
    } else if (state.status === 'ended') {
      const players = state.players || [];
      const myRank = players.findIndex(function (p) { return p.id === me.id; });
      html =
        '<h1>Game over!</h1>' +
        '<div class="big-result correct">Final score: ' + (me.score || 0) + '</div>' +
        '<div class="points-gained">Final rank: #' + (myRank >= 0 ? myRank + 1 : '-') + '</div>' +
        '<p style="margin-top:28px;"><a href="leave.php" class="btn">Join another game</a></p>';
    }

    app.innerHTML = html;

    app.querySelectorAll('.answer-btn[data-option]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (lockedIn) return;
        lockedIn = true;
        app.querySelectorAll('.answer-btn').forEach(function (b) { b.disabled = true; });
        fetch('../api/player_answer.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'selected_option=' + encodeURIComponent(btn.dataset.option),
        })
          .then(function (r) { if (!r.ok) lockedIn = false; })
          .catch(function () { lockedIn = false; })
          .then(poll);
      });
    });
  }

  function poll() {
    fetch('../api/game_state.php?game=' + encodeURIComponent(gameId))
      .then(function (r) { return r.json(); })
      .then(render)
      .catch(function () { /* keep last render, try again next tick */ });
  }

  poll();
  setInterval(poll, 1000);
})();
