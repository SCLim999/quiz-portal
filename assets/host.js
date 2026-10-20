(function () {
  'use strict';

  const app = document.getElementById('app');
  if (!app) return;
  const gameId = app.dataset.gameId;
  const quizTitle = app.dataset.quizTitle || '';
  const sound = window.QuizSound || { play: function () {}, startLobby: function () {}, stopLobby: function () {} };
  const fx = window.QuizFX || {
    reduced: function () { return true; }, confetti: function () {}, rain: function () {}, fireworks: function () {},
    countUp: function (el, from, to) { if (el) el.textContent = to; }, timerClass: function () {},
    streakTier: function () { return 0; }, flame: function () { return ''; },
  };

  const SHAPES = { a: '▲', b: '◆', c: '●', d: '■' };
  let lastSig = '';
  let lastState = null;
  let busy = false;
  let lastTickSecond = null;
  let lastScreenKey = '';
  let boardSnap = null;
  let knownPlayers = new Set();
  let lastReadyCount = null;
  let countdownTimer = null;
  let auto = true;
  try { auto = localStorage.getItem('qp_auto') !== '0'; } catch (e) { /* ignore */ }

  function av(key, size) {
    return window.QuizAvatars ? window.QuizAvatars.html(key, size) : '';
  }

  function esc(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  function imgSrc(url) {
    return /^https?:\/\//i.test(url) ? url : '../' + url;
  }

  function teamChip(team, names) {
    if (!team) return '';
    return '<span class="team-chip team-' + team + '">' + esc(names[team - 1]) + '</span>';
  }

  const TEAM_NAMES = ['Red', 'Blue', 'Yellow', 'Green', 'Purple', 'Orange'];

  function post(url, params) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(params).toString(),
    }).then(function (r) { return r.json(); });
  }

  function advance() {
    if (busy) return Promise.resolve();
    busy = true;
    return post('../api/game_next.php', { game_id: gameId })
      .catch(function () { /* next poll shows the real state */ })
      .then(function () { busy = false; return poll(); });
  }

  function control(action, extra) {
    return post('../api/game_control.php', Object.assign({ game_id: gameId, action: action }, extra || {}))
      .catch(function () { /* ignore */ })
      .then(poll);
  }

  function isGetReady(state) {
    return state.status === 'question' && !!state.question && state.question.starts_in > 0;
  }

  // A new "screen" (status, question, countdown or not) gets the entrance animations.
  function screenKey(state) {
    return state.status + ':' + state.current_question_index + ':' + (isGetReady(state) ? 'ready' : '');
  }

  function signature(state) {
    const copy = JSON.parse(JSON.stringify(state));
    if (copy.question) {
      delete copy.question.remaining_seconds;
      copy.question.starts_in = copy.question.starts_in > 0 ? 1 : 0;
    }
    return JSON.stringify(copy) + '|' + auto;
  }

  function startCountdown(seconds) {
    clearInterval(countdownTimer);
    const deadline = performance.now() + seconds * 1000;
    let shown = Math.min(3, Math.ceil(seconds));
    sound.play('count');
    countdownTimer = setInterval(function () {
      const left = deadline - performance.now();
      const n = Math.min(3, Math.ceil(left / 1000));
      if (n !== shown && n > 0) {
        shown = n;
        const el = document.getElementById('gr-num');
        if (el) {
          el.textContent = n;
          el.classList.remove('tick');
          void el.offsetWidth;
          el.classList.add('tick');
        }
        sound.play('count');
      }
      if (left <= 0) {
        clearInterval(countdownTimer);
        countdownTimer = null;
        poll();
      }
    }, 80);
  }

  function streakTag(streak) {
    if (streak < 2) return '';
    const tier = fx.streakTier(streak);
    return ' <span class="streak-tag' + (tier > 1 ? ' tier-' + tier : '') + '">' + (tier ? fx.flame(tier) + ' ' : '') + streak + ' in a row</span>';
  }

  function fireBanner(players) {
    const hot = players.filter(function (p) { return p.streak >= 3; }).sort(function (a, b) { return b.streak - a.streak; });
    if (!hot.length) return '';
    const top = hot[0];
    const tier = Math.max(1, fx.streakTier(top.streak));
    return (
      '<div class="fire-host"><span class="fire-banner tier-' + tier + '">' + fx.flame(tier) + ' <strong>' + esc(top.nickname) + '</strong> is on fire! ' + top.streak + ' in a row' +
      (hot.length > 1 ? ' (+' + (hot.length - 1) + ' more)' : '') + '</span></div>'
    );
  }

  function takeSnapshot(players) {
    boardSnap = {};
    players.forEach(function (p, i) { boardSnap[p.id] = { score: p.score, idx: i }; });
  }

  // Rows slide to their new place and scores count up from where they were before this question.
  function animateBoard() {
    const rows = app.querySelectorAll('.leaderboard-list li[data-pid]');
    if (!rows.length || !boardSnap) return;
    const h = rows[0].offsetHeight + 8;
    rows.forEach(function (row, i) {
      const old = boardSnap[row.dataset.pid];
      const scoreEl = row.querySelector('.lb-score');
      if (!old || !scoreEl) return;
      fx.countUp(scoreEl, old.score, parseInt(scoreEl.dataset.score, 10), 1000, 700);
      const dy = Math.max(-10, Math.min(10, old.idx - i)) * h;
      if (dy && !fx.reduced() && row.animate) {
        row.animate([{ transform: 'translateY(' + dy + 'px)' }, { transform: 'none' }], { duration: 900, delay: 700, easing: 'cubic-bezier(0.3, 0.8, 0.3, 1)', fill: 'backwards' });
      }
    });
  }

  function tiles(q, state) {
    const letters = q.type === 'tf' ? ['a', 'b'] : ['a', 'b', 'c', 'd'];
    const reveal = state.status === 'reveal';
    const correct = q.correct_set || '';
    const dist = q.answer_distribution || {};
    const maxCount = Math.max(1, dist.a || 0, dist.b || 0, dist.c || 0, dist.d || 0);
    return (
      '<div class="answer-grid">' +
      letters.map(function (l) {
        const isCorrect = reveal && correct.indexOf(l) !== -1;
        const cls = reveal ? (isCorrect ? ' correct' : ' wrong') : '';
        const extra = reveal
          ? ' &mdash; ' + (dist[l] || 0) + '<span class="tile-bar" style="width:' + Math.round(((dist[l] || 0) / maxCount) * 100) + '%"></span>'
          : '';
        return (
          '<div class="answer-btn opt-' + l + cls + '"><span class="shape">' + SHAPES[l] + (isCorrect ? ' ✓' : '') + '</span>' +
          esc(q['option_' + l]) + extra + '</div>'
        );
      }).join('') +
      '</div>'
    );
  }

  function boardRows(players, limit) {
    return players.slice(0, limit).map(function (p, i) {
      return (
        '<li data-pid="' + p.id + '" style="--i:' + i + '"><span><span class="rank">#' + p.rank + '</span>' + av(p.avatar, 'sm') + esc(p.nickname) +
        (p.team ? ' ' + teamChip(p.team, TEAM_NAMES) : '') +
        streakTag(p.streak) +
        '</span><span><span class="lb-score" data-score="' + p.score + '">' + p.score + '</span>' +
        ' <button type="button" class="chip-x" data-act="kick" data-player="' + p.id + '" data-name="' + esc(p.nickname) + '" title="Remove player" aria-label="Remove ' + esc(p.nickname) + '">&times;</button></span></li>'
      );
    }).join('');
  }

  function teamBoard(teams) {
    if (!teams || !teams.length) return '';
    return (
      '<div class="team-board">' +
      teams.map(function (t, i) {
        return (
          '<div class="team-row team-bg-' + t.team + '" style="--i:' + i + '"><span class="rank">#' + (i + 1) + '</span>' +
          '<strong>Team ' + esc(t.name) + '</strong><span class="team-meta">' + t.members + ' player' + (t.members === 1 ? '' : 's') + ' &middot; avg ' + t.avg + '</span>' +
          '<span class="team-score">' + t.total + '</span></div>'
        );
      }).join('') +
      '</div>'
    );
  }

  function controlBar(state, nextLabel, extras) {
    return (
      '<div class="host-controls">' +
      '<button type="button" class="btn" data-act="advance">' + nextLabel + '</button>' +
      (extras || '') +
      '<button type="button" class="btn btn-ghost" data-act="control" data-do="end">End game</button>' +
      '</div>'
    );
  }

  function render(state, fresh) {
    let html = '';
    const players = state.players || [];
    let afterRender = null;

    if (state.status === 'lobby') {
      const byTeam = state.team_count > 0;
      html =
        '<h1>' + esc(quizTitle) + '</h1>' +
        '<div class="pin-display"><div class="label">Game code</div><div class="pin-code">' + esc(state.pin) + '</div></div>' +
        joinBlock(state.pin) +
        '<div class="note-row">' +
        (state.require_id ? '<span class="lobby-note">Students log in with their student ID</span>' : '') +
        (byTeam ? '<span class="lobby-note">' + state.team_count + ' teams</span>' : '') +
        (state.timed === false ? '<span class="lobby-note">No timer</span>' : '') +
        (state.locked ? '<span class="lobby-note warn">Room locked</span>' : '') +
        '</div>' +
        '<p class="ready-count"><span class="count-num' + (lastReadyCount !== null && lastReadyCount !== players.length ? ' bump' : '') + '">' + players.length + '</span> player' + (players.length === 1 ? '' : 's') + ' ready</p>' +
        '<div class="player-chips">' +
        players.map(function (p) {
          return (
            '<span class="player-chip' + (p.team ? ' team-border-' + p.team : '') + (knownPlayers.has(p.id) ? '' : ' pop-in') + '">' + av(p.avatar, 'sm') + esc(p.nickname) +
            ' <button type="button" class="chip-x" data-act="kick" data-player="' + p.id + '" data-name="' + esc(p.nickname) + '" title="Remove player" aria-label="Remove ' + esc(p.nickname) + '">&times;</button></span>'
          );
        }).join('') +
        '</div>' +
        '<div class="host-controls">' +
        '<button type="button" class="btn" data-act="advance">' + (players.length ? 'Start game' : 'Start game anyway') + '</button>' +
        '<button type="button" class="btn btn-ghost" data-act="control" data-do="' + (state.locked ? 'unlock' : 'lock') + '">' + (state.locked ? 'Unlock room' : 'Lock room') + '</button>' +
        '</div>';
      lastReadyCount = players.length;
      players.forEach(function (p) { knownPlayers.add(p.id); });
    } else if (isGetReady(state)) {
      const q = state.question;
      html =
        '<p class="muted-light">Question ' + (state.current_question_index + 1) + ' of ' + state.total_questions + '</p>' +
        '<div class="get-ready"><div class="gr-label">Get ready!</div><div class="gr-num tick" id="gr-num">' + Math.min(3, Math.ceil(q.starts_in)) + '</div>' +
        (q.type === 'multi' ? '<div class="gr-q">Select all that apply</div>' : '') + '</div>' +
        '<div class="host-controls"><button type="button" class="btn btn-ghost" data-act="control" data-do="end">End game</button></div>';
    } else if (state.status === 'question' && state.question) {
      const q = state.question;
      const timed = state.timed !== false;
      const pct = Math.max(0, Math.min(100, (q.remaining_seconds / q.time_limit_seconds) * 100));
      html =
        '<p class="muted-light">Question ' + (state.current_question_index + 1) + ' of ' + state.total_questions +
        (timed ? '' : ' &middot; No timer') +
        (q.type === 'multi' ? ' &middot; Select all that apply' : '') + '</p>' +
        (state.paused ? '<div class="paused-banner">Game paused</div>' : '') +
        '<div class="question-text">' + esc(q.question_text) + '</div>' +
        (q.image_url ? '<img class="question-img" src="' + esc(imgSrc(q.image_url)) + '" alt="">' : '') +
        (timed ? '<div class="timer-bar-wrap"><div class="timer-bar" id="timer-bar" style="width:' + pct + '%"></div></div>' : '') +
        tiles(q, state) +
        '<p class="answered-note' + (timed ? '' : ' big') + '">' + (state.answered_count || 0) + ' of ' + (state.player_count || 0) + ' answered</p>' +
        controlBar(state, 'Show results',
          (timed ? '<button type="button" class="btn btn-ghost" data-act="control" data-do="' + (state.paused ? 'resume' : 'pause') + '">' + (state.paused ? 'Resume' : 'Pause') + '</button>' : '') +
          '<button type="button" class="btn btn-ghost" data-act="control" data-do="skip">Skip question</button>') +
        '<label class="auto-toggle"><input type="checkbox" id="auto-toggle"' + (auto ? ' checked' : '') + '> Auto-advance when everyone has answered' + (timed ? ' or time is up' : '') + '</label>';
    } else if (state.status === 'reveal' && state.question) {
      const q = state.question;
      html =
        '<div class="question-text">' + esc(q.question_text) + '</div>' +
        (q.image_url ? '<img class="question-img" src="' + esc(imgSrc(q.image_url)) + '" alt="">' : '') +
        tiles(q, state) +
        (q.explanation ? '<div class="explain-box"><strong>Why?</strong> ' + esc(q.explanation) + '</div>' : '') +
        controlBar(state, 'Show leaderboard');
    } else if (state.status === 'leaderboard') {
      const isLast = state.current_question_index + 1 >= state.total_questions;
      html =
        '<h1>Leaderboard</h1>' +
        fireBanner(players) +
        teamBoard(state.teams) +
        '<ul class="leaderboard-list">' + boardRows(players, 10) + '</ul>' +
        controlBar(state, isLast ? 'Finish game' : 'Next question');
      if (fresh) afterRender = animateBoard;
    } else if (state.status === 'ended') {
      const top = players.slice(0, 3);
      const order = [1, 0, 2];
      const badges = state.badges || {};
      const badgeRows = players.filter(function (p) { return (badges[p.id] || []).length; }).slice(0, 8);
      html =
        '<h1>Final results</h1>' +
        '<div class="podium">' +
        order.filter(function (i) { return top[i]; }).map(function (i) {
          const cls = i === 0 ? 'first' : i === 1 ? 'second' : 'third';
          return '<div class="place ' + cls + '">' + av(top[i].avatar, 'md') + '<div>' + esc(top[i].nickname) + '</div><div>' + top[i].score + '</div></div>';
        }).join('') +
        '</div>' +
        teamBoard(state.teams) +
        (badgeRows.length
          ? '<div class="badge-board"><h2>Badges</h2>' + badgeRows.map(function (p) {
            return '<div class="badge-row">' + av(p.avatar, 'xs') + '<strong>' + esc(p.nickname) + '</strong>' + badges[p.id].map(function (b) { return '<span class="badge-pill">' + esc(b) + '</span>'; }).join('') + '</div>';
          }).join('') + '</div>'
          : '') +
        '<div class="host-controls">' +
        '<a href="index.php" class="btn">Host another game</a>' +
        '<a href="../admin/game_report.php?id=' + gameId + '" class="btn btn-ghost">Full report</a>' +
        '</div>';
      if (fresh) {
        afterRender = function () {
          setTimeout(function () { fx.fireworks(6); fx.rain(2600); }, 3500);
        };
      }
    }

    // Entrance animations only play when the screen really changed, not on every refresh of the same screen.
    app.classList.remove('fresh');
    app.innerHTML = html;
    if (fresh) {
      void app.offsetWidth;
      app.classList.add('fresh');
    }
    if (state.status === 'question') updateTimer(state);
    if (afterRender) afterRender();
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
      '<a class="join-url" href="' + esc(j.url) + '" target="_blank" rel="noopener">' + esc(j.url.replace(/^https?:\/\//, '')) + '</a></div>' +
      '</div>'
    );
  }

  function updateTimer(state) {
    const bar = document.getElementById('timer-bar');
    if (!bar || !state.question) return;
    bar.style.width = Math.max(0, Math.min(100, (state.question.remaining_seconds / state.question.time_limit_seconds) * 100)) + '%';
    fx.timerClass(bar, state.question.remaining_seconds, state.question.time_limit_seconds);
  }

  function playSounds(prev, state) {
    const prevStatus = prev ? prev.status : null;
    if (state.status !== prevStatus) {
      sound.stopLobby();
      lastTickSecond = null;
      if (state.status === 'lobby') sound.startLobby();
      else if (state.status === 'reveal') sound.play('reveal');
      else if (state.status === 'ended') {
        sound.play('drumroll');
        setTimeout(function () { sound.play('fanfare'); }, 3300);
      }
    }
    // The "start" sound marks the moment the countdown ends and the question timer begins.
    if (state.status === 'question' && !isGetReady(state) && (!prev || prev.status !== 'question' || isGetReady(prev))) {
      sound.play('start');
    }
    if (state.status === 'question' && state.timed !== false && !state.paused && state.question && !isGetReady(state)) {
      const left = Math.ceil(state.question.remaining_seconds);
      if (left <= 5 && left > 0 && left !== lastTickSecond) {
        lastTickSecond = left;
        sound.play('tick');
      }
    }
  }

  function autoAdvance(state) {
    if (!auto || busy || state.status !== 'question' || state.paused || !state.question || isGetReady(state)) return;
    const everyoneDone = state.player_count > 0 && state.answered_count >= state.player_count;
    if (everyoneDone || (state.timed !== false && state.question.remaining_seconds <= 0)) advance();
  }

  function poll() {
    return fetch('../api/game_state.php?game=' + encodeURIComponent(gameId))
      .then(function (r) { return r.json(); })
      .then(function (state) {
        if (state.error) return;
        // Remember everyone's score as the question begins, so the leaderboard can animate from there.
        if (state.status === 'question' && (!lastState || lastState.status !== 'question')) takeSnapshot(state.players || []);
        const sig = signature(state);
        if (sig !== lastSig) {
          const key = screenKey(state);
          render(state, key !== lastScreenKey);
          lastScreenKey = key;
          lastSig = sig;
        } else {
          updateTimer(state);
        }
        if (isGetReady(state)) {
          if (!countdownTimer) startCountdown(state.question.starts_in);
        } else if (countdownTimer) {
          clearInterval(countdownTimer);
          countdownTimer = null;
        }
        playSounds(lastState, state);
        lastState = state;
        autoAdvance(state);
      })
      .catch(function () { /* keep the last screen, try again next tick */ });
  }

  app.addEventListener('click', function (e) {
    const el = e.target.closest('[data-act]');
    if (!el) return;
    const act = el.dataset.act;
    if (act === 'advance') {
      advance();
    } else if (act === 'control') {
      const what = el.dataset.do;
      if (what === 'end' && !window.confirm('End the game now? Scores so far are kept.')) return;
      if (what === 'skip' && !window.confirm('Skip this question? Nobody scores for it.')) return;
      control(what);
    } else if (act === 'kick') {
      if (window.confirm('Remove ' + el.dataset.name + ' from the game?')) control('kick', { player_id: el.dataset.player });
    }
  });

  app.addEventListener('change', function (e) {
    if (e.target.id !== 'auto-toggle') return;
    auto = e.target.checked;
    try { localStorage.setItem('qp_auto', auto ? '1' : '0'); } catch (err) { /* ignore */ }
    lastSig = '';
    poll();
  });

  poll();
  setInterval(poll, 1000);
})();
