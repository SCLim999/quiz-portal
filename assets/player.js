(function () {
  'use strict';

  const app = document.getElementById('app');
  if (!app) return;
  const gameId = app.dataset.gameId;
  const sound = window.QuizSound || { play: function () {}, startLobby: function () {}, stopLobby: function () {} };

  const SHAPES = { a: '▲', b: '◆', c: '●', d: '■' };
  const TEAM_NAMES = ['Red', 'Blue', 'Yellow', 'Green', 'Purple', 'Orange'];

  let lastSig = '';
  let lastState = null;
  let lockedForQuestion = null;
  let selected = new Set();
  let sending = false;
  let notice = '';
  let avatarOpen = false;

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

  function ordinal(n) {
    const s = ['th', 'st', 'nd', 'rd'];
    const v = n % 100;
    return n + (s[(v - 20) % 10] || s[v] || s[0]);
  }

  function pct(q) {
    return Math.max(0, Math.min(100, (q.remaining_seconds / q.time_limit_seconds) * 100));
  }

  function teamChip(me) {
    return me && me.team ? '<span class="team-chip team-' + me.team + '">Team ' + esc(me.team_name || TEAM_NAMES[me.team - 1]) + '</span>' : '';
  }

  function rankLine(me) {
    if (!me || !me.rank) return '';
    let text = 'You are ' + ordinal(me.rank) + ' of ' + me.total_players;
    if (me.behind_points > 0 && me.ahead_name) text += ' &middot; ' + me.behind_points + ' point' + (me.behind_points === 1 ? '' : 's') + ' behind ' + esc(me.ahead_name);
    else if (me.rank === 1) text += ' &middot; in the lead!';
    return '<div class="rank-line">' + text + '</div>';
  }

  function optionButtons(q) {
    const letters = q.type === 'tf' ? ['a', 'b'] : ['a', 'b', 'c', 'd'];
    return (
      '<div class="answer-grid' + (q.type === 'tf' ? ' two' : '') + '">' +
      letters.map(function (l) {
        const on = selected.has(l);
        return (
          '<button type="button" class="answer-btn opt-' + l + (on ? ' picked' : '') + '" data-opt="' + l + '">' +
          '<span class="shape">' + SHAPES[l] + '</span>' + esc(q['option_' + l]) + (q.type === 'multi' && on ? ' <span class="tick">✓</span>' : '') + '</button>'
        );
      }).join('') +
      '</div>' +
      (q.type === 'multi' ? '<button type="button" class="btn submit-multi" data-submit="1"' + (selected.size ? '' : ' disabled') + '>Submit answer</button>' : '')
    );
  }

  function questionHead(q) {
    return (
      '<div class="question-text small">' + esc(q.question_text) + '</div>' +
      (q.image_url ? '<img class="question-img" src="' + esc(imgSrc(q.image_url)) + '" alt="">' : '') +
      (q.type === 'multi' ? '<p class="muted-light">Select all that apply, then submit.</p>' : '')
    );
  }

  function render(state) {
    const me = state.me || {};
    let html = '';

    if (state.error || !state.status) {
      app.innerHTML =
        '<div class="big-result wrong">Game not available</div>' +
        '<p class="status-msg">' + esc(state.error || 'Something went wrong.') + '</p>' +
        '<a href="leave.php" class="btn">Join another game</a>';
      return;
    }

    if (state.status === 'lobby') {
      html =
        '<div class="me-avatar">' + av(me.avatar, 'xl') + '</div>' +
        '<div class="pin-display"><div class="label">You\'re in!</div><div class="pin-code" style="font-size:1.8rem;">' + esc(me.nickname || '') + '</div></div>' +
        (me.team ? '<p>' + teamChip(me) + '</p>' : '') +
        '<button type="button" class="btn btn-ghost" data-act="avatar-toggle">' + (avatarOpen ? 'Close' : 'Change avatar') + '</button>' +
        (avatarOpen ? '<div class="avatar-panel"><div id="avatar-picker"></div></div>' : '') +
        '<p class="status-msg">Waiting for the host to start the game…</p>';
    } else if (state.status === 'question' && state.question) {
      const q = state.question;
      if (lockedForQuestion !== q.id && state.my_answer) lockedForQuestion = q.id;
      const locked = lockedForQuestion === q.id;
      const timeUp = q.remaining_seconds <= 0;
      const bar = '<div class="timer-bar-wrap"><div class="timer-bar" id="timer-bar" style="width:' + pct(q) + '%"></div></div>';

      if (state.paused) {
        html = '<div class="paused-banner">Game paused by the host</div>' + questionHead(q) + '<p class="status-msg">Hang on…</p>';
      } else if (locked) {
        html = '<div class="question-text">Answer locked in!</div>' + bar + '<p class="status-msg">Waiting for the other players…</p>';
      } else if (timeUp) {
        html = '<div class="big-result wrong">Time\'s up!</div><p class="status-msg">Waiting for the results…</p>';
      } else {
        html = bar + questionHead(q) + (notice ? '<p class="error-light">' + esc(notice) + '</p>' : '') + optionButtons(q);
      }
    } else if (state.status === 'reveal' && state.question) {
      const q = state.question;
      const mine = state.my_answer;
      const correct = q.correct_set || '';
      const answerText = correct.split('').map(function (l) { return SHAPES[l] + ' ' + esc(q['option_' + l]); }).join('<br>');
      if (mine) {
        html =
          '<div class="big-result ' + (mine.is_correct ? 'correct' : 'wrong') + '">' + (mine.is_correct ? 'Correct!' : 'Incorrect') + '</div>' +
          '<div class="points-gained">+' + mine.points_awarded + ' points' + (mine.bonus_points > 0 ? ' <span class="streak-tag">+' + mine.bonus_points + ' streak bonus</span>' : '') + '</div>' +
          (mine.is_correct && me.streak >= 2 ? '<div class="streak-line">' + me.streak + ' in a row. Keep it going!</div>' : '') +
          (!mine.is_correct ? '<div class="points-gained">Streak reset</div>' : '');
      } else {
        html = '<div class="big-result wrong">Time\'s up!</div><div class="points-gained">You didn\'t answer in time.</div>';
      }
      html +=
        '<div class="answer-reveal"><div class="label">Correct answer' + (correct.length > 1 ? 's' : '') + '</div>' + answerText + '</div>' +
        (q.explanation ? '<div class="explain-box"><strong>Why?</strong> ' + esc(q.explanation) + '</div>' : '') +
        '<div class="points-gained" style="margin-top:14px;">Total score: ' + (me.score || 0) + '</div>' +
        rankLine(me) + (me.team ? '<p>' + teamChip(me) + '</p>' : '');
    } else if (state.status === 'leaderboard') {
      const players = state.players || [];
      html =
        '<h1>Leaderboard</h1>' + rankLine(me) +
        (state.teams && state.teams.length
          ? '<div class="team-board">' + state.teams.map(function (t, i) {
            return '<div class="team-row team-bg-' + t.team + '"><span class="rank">#' + (i + 1) + '</span><strong>Team ' + esc(t.name) + '</strong><span class="team-score">' + t.avg + ' avg</span></div>';
          }).join('') + '</div>'
          : '') +
        '<ul class="leaderboard-list">' +
        players.slice(0, 5).map(function (p) {
          return '<li class="' + (p.id === me.id ? 'me' : '') + '"><span><span class="rank">#' + p.rank + '</span>' + av(p.avatar, 'sm') + esc(p.nickname) + '</span><span>' + p.score + '</span></li>';
        }).join('') +
        '</ul>' +
        '<p class="status-msg">Waiting for the next question…</p>';
    } else if (state.status === 'ended') {
      const badges = (state.badges && state.badges[me.id]) || [];
      const teamPlace = state.teams && me.team ? state.teams.findIndex(function (t) { return t.team === me.team; }) + 1 : 0;
      html =
        '<div class="me-avatar">' + av(me.avatar, 'lg') + '</div>' +
        '<h1>Game over!</h1>' +
        '<div class="big-result correct">Final score: ' + (me.score || 0) + '</div>' +
        '<div class="points-gained">Final rank: ' + (me.rank ? ordinal(me.rank) : '-') + (me.total_players ? ' of ' + me.total_players : '') + '</div>' +
        (teamPlace ? '<p>' + teamChip(me) + ' finished ' + ordinal(teamPlace) + '</p>' : '') +
        (badges.length ? '<div class="badge-board"><h2>Your badges</h2><div class="badge-row">' + badges.map(function (b) { return '<span class="badge-pill">' + esc(b) + '</span>'; }).join('') + '</div></div>' : '') +
        '<p style="margin-top:28px;"><a href="leave.php" class="btn">Join another game</a></p>' +
        (state.require_id ? '<p><a href="me.php" class="btn btn-ghost">My results</a></p>' : '');
    }

    app.innerHTML = html;

    const pickerBox = document.getElementById('avatar-picker');
    if (pickerBox && window.QuizAvatars) window.QuizAvatars.picker(pickerBox, me.avatar, chooseAvatar);
  }

  function chooseAvatar(key) {
    fetch('../api/player_avatar.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'avatar=' + encodeURIComponent(key),
    })
      .catch(function () { /* the next poll shows the real avatar */ })
      .then(function () { avatarOpen = false; lastSig = ''; return poll(); });
  }

  function signature(state) {
    const copy = JSON.parse(JSON.stringify(state));
    if (copy.question) {
      copy.timeUp = copy.question.remaining_seconds <= 0;
      delete copy.question.remaining_seconds;
    }
    return JSON.stringify(copy) + '|' + lockedForQuestion + '|' + notice + '|' + Array.from(selected).join('') + '|' + avatarOpen;
  }

  function playSounds(prev, state) {
    const was = prev ? prev.status : null;
    if (state.status === was) return;
    if (state.status === 'reveal' && state.my_answer) sound.play(state.my_answer.is_correct ? 'correct' : 'wrong');
    else if (state.status === 'ended') sound.play('fanfare');
    else if (state.status === 'question') sound.play('start');
  }

  function poll() {
    return fetch('../api/game_state.php?game=' + encodeURIComponent(gameId))
      .then(function (r) { return r.json(); })
      .then(function (state) {
        if (state.question && lastState && lastState.question && state.question.id !== lastState.question.id) {
          selected = new Set();
          notice = '';
        }
        const sig = signature(state);
        if (sig !== lastSig) {
          render(state);
          lastSig = sig;
        } else {
          const bar = document.getElementById('timer-bar');
          if (bar && state.question) bar.style.width = pct(state.question) + '%';
        }
        playSounds(lastState, state);
        lastState = state;
      })
      .catch(function () { /* keep the last screen, try again next tick */ });
  }

  function send(selection) {
    if (sending || !lastState || !lastState.question) return;
    sending = true;
    const qid = lastState.question.id;
    notice = '';
    fetch('../api/player_answer.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'selected_option=' + encodeURIComponent(selection),
    })
      .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
      .then(function (res) {
        if (res.ok) lockedForQuestion = qid;
        else notice = res.data.error || 'Could not send your answer';
      })
      .catch(function () { notice = 'Connection problem. Try again.'; })
      .then(function () { sending = false; lastSig = ''; return poll(); });
  }

  app.addEventListener('click', function (e) {
    if (e.target.closest('[data-act="avatar-toggle"]')) {
      avatarOpen = !avatarOpen;
      lastSig = '';
      if (lastState) render(lastState);
      return;
    }
    const opt = e.target.closest('[data-opt]');
    const submit = e.target.closest('[data-submit]');
    if (!lastState || !lastState.question) return;
    if (opt) {
      if (lastState.question.type === 'multi') {
        const l = opt.dataset.opt;
        if (selected.has(l)) selected.delete(l); else selected.add(l);
        lastSig = '';
        render(lastState);
      } else {
        send(opt.dataset.opt);
      }
    } else if (submit && selected.size) {
      send(Array.from(selected).sort().join(''));
    }
  });

  poll();
  setInterval(poll, 1000);
})();
