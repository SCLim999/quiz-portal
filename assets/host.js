(function () {
  'use strict';

  const app = document.getElementById('app');
  if (!app) return;
  const gameId = app.dataset.gameId;
  const quizTitle = app.dataset.quizTitle || '';

  const OPTION_LABELS = { a: '▲', b: '◆', c: '●', d: '■' };
  let lastStatus = null;
  let advancing = false;

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  const joinCache = {};

  function joinBlock(pin) {
    if (!joinCache[pin]) {
      const url = new URL('../j/' + pin, window.location.href).href;
      let svg = '';
      try {
        const qr = qrcode(0, 'M');
        qr.addData(url);
        qr.make();
        svg = qr.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
      } catch (e) { /* QR library missing: still show the link */ }
      joinCache[pin] = { url: url, svg: svg };
    }
    const j = joinCache[pin];
    return (
      '<div class="join-panel">' +
      (j.svg ? '<div class="join-qr">' + j.svg + '</div>' : '') +
      '<div class="join-text"><div class="label">Scan or go to</div>' +
      '<a class="join-url" href="' + escapeHtml(j.url) + '" target="_blank" rel="noopener">' + escapeHtml(j.url.replace(/^https?:\/\//, '')) + '</a></div>' +
      '</div>'
    );
  }

  function advanceBtn(label) {
    return '<button type="button" id="advance-btn" class="btn">' + label + '</button>';
  }

  function render(state) {
    let html = '';

    if (state.status === 'lobby') {
      const players = state.players || [];
      html =
        '<h1>' + escapeHtml(quizTitle) + '</h1>' +
        '<div class="pin-display"><div class="label">Game code</div><div class="pin-code">' + state.pin + '</div></div>' +
        joinBlock(state.pin) +
        (state.require_id ? '<p class="lobby-note">Students log in with their student ID</p>' : '') +
        '<p>' + players.length + ' player' + (players.length === 1 ? '' : 's') + ' joined</p>' +
        '<div class="player-chips">' +
        players.map(function (p) { return '<span class="player-chip">' + escapeHtml(p.nickname) + '</span>'; }).join('') +
        '</div>' +
        advanceBtn(players.length ? 'Start game' : 'Start game anyway');
    } else if (state.status === 'question' && state.question) {
      const q = state.question;
      const pct = Math.max(0, Math.min(100, (q.remaining_seconds / q.time_limit_seconds) * 100));
      html =
        '<p class="muted" style="color:#fff;opacity:.8;">Question ' + (state.current_question_index + 1) + ' of ' + state.total_questions + '</p>' +
        '<div class="question-text">' + escapeHtml(q.question_text) + '</div>' +
        '<div class="timer-bar-wrap"><div class="timer-bar" id="timer-bar" style="width:' + pct + '%"></div></div>' +
        '<div class="answer-grid">' +
        ['a', 'b', 'c', 'd'].map(function (letter) {
          return '<div class="answer-btn opt-' + letter + '"><span class="shape">' + OPTION_LABELS[letter] + '</span>' + escapeHtml(q['option_' + letter]) + '</div>';
        }).join('') +
        '</div>' +
        '<div style="margin-top:20px;">' + advanceBtn('Show results') + '</div>';
    } else if (state.status === 'reveal' && state.question) {
      const q = state.question;
      const dist = q.answer_distribution || { a: 0, b: 0, c: 0, d: 0 };
      const maxCount = Math.max(1, dist.a, dist.b, dist.c, dist.d);
      html =
        '<div class="question-text">' + escapeHtml(q.question_text) + '</div>' +
        '<div class="answer-grid">' +
        ['a', 'b', 'c', 'd'].map(function (letter) {
          const isCorrect = letter === q.correct_option;
          const barPct = Math.round((dist[letter] / maxCount) * 100);
          return (
            '<div class="answer-btn opt-' + letter + (isCorrect ? ' correct' : ' wrong') + '">' +
            '<span class="shape">' + OPTION_LABELS[letter] + (isCorrect ? ' ✓' : '') + '</span>' +
            escapeHtml(q['option_' + letter]) + ' &mdash; ' + dist[letter] +
            '<div style="position:absolute;left:0;bottom:0;height:4px;background:#fff;width:' + barPct + '%;"></div>' +
            '</div>'
          );
        }).join('') +
        '</div>' +
        '<div style="margin-top:20px;">' + advanceBtn('Show leaderboard') + '</div>';
      // answer-btn needs relative positioning for the mini bar
      html = html.replace(/class="answer-btn/g, 'style="position:relative;" class="answer-btn');
    } else if (state.status === 'leaderboard') {
      const players = (state.players || []).slice(0, 10);
      const isLast = state.current_question_index + 1 >= state.total_questions;
      html =
        '<h1>Leaderboard</h1>' +
        '<ul class="leaderboard-list">' +
        players.map(function (p, i) {
          return '<li><span><span class="rank">#' + (i + 1) + '</span>' + escapeHtml(p.nickname) + '</span><span>' + p.score + '</span></li>';
        }).join('') +
        '</ul>' +
        advanceBtn(isLast ? 'End game' : 'Next question');
    } else if (state.status === 'ended') {
      const players = (state.players || []).slice(0, 3);
      const order = [1, 0, 2];
      html =
        '<h1>Final results</h1>' +
        '<div class="podium">' +
        order.filter(function (i) { return players[i]; }).map(function (i) {
          const cls = i === 0 ? 'first' : i === 1 ? 'second' : 'third';
          return '<div class="place ' + cls + '"><div>' + escapeHtml(players[i].nickname) + '</div><div>' + players[i].score + '</div></div>';
        }).join('') +
        '</div>' +
        '<a href="index.php" class="btn">Host another game</a>';
    }

    app.innerHTML = html;

    const btn = document.getElementById('advance-btn');
    if (btn) {
      btn.addEventListener('click', function () {
        if (advancing) return;
        advancing = true;
        btn.disabled = true;
        fetch('../api/game_next.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'game_id=' + encodeURIComponent(gameId),
        })
          .then(function () { advancing = false; poll(); })
          .catch(function () { advancing = false; btn.disabled = false; });
      });
    }
  }

  function poll() {
    fetch('../api/game_state.php?game=' + encodeURIComponent(gameId))
      .then(function (r) { return r.json(); })
      .then(function (state) {
        render(state);
        lastStatus = state.status;
      })
      .catch(function () { /* keep last render, try again next tick */ });
  }

  poll();
  setInterval(poll, 1000);
})();
