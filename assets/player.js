(function () {
  'use strict';

  const app = document.getElementById('app');
  if (!app) return;
  const gameId = app.dataset.gameId;
  const sound = window.QuizSound || { play: function () {}, startLobby: function () {}, stopLobby: function () {} };

  const fx = window.QuizFX || {
    reduced: function () { return true; }, confetti: function () {}, rain: function () {}, fireworks: function () {},
    countUp: function (el, from, to) { if (el) el.textContent = to; }, timerClass: function () {},
    streakTier: function () { return 0; }, flame: function () { return ''; },
  };

  const SHAPES = { a: '▲', b: '◆', c: '●', d: '■' };
  const TEAM_NAMES = ['Red', 'Blue', 'Yellow', 'Green', 'Purple', 'Orange'];

  let lastScreenKey = '';
  let scoreAtQuestionStart = null;
  let countdownTimer = null;
  let lastSig = '';
  let lastState = null;
  let lockedForQuestion = null;
  let selected = new Set();
  let sending = false;
  let notice = '';
  let avatarOpen = false;
  let nickOpen = false;
  let nickError = '';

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
    const keys = q.type === 'tf' ? ['T', 'F'] : ['A', 'B', 'C', 'D'];
    return (
      '<div class="answer-grid' + (q.type === 'tf' ? ' two' : '') + '">' +
      letters.map(function (l, i) {
        const on = selected.has(l);
        return (
          '<button type="button" class="answer-btn opt-' + l + (on ? ' picked' : '') + '" data-opt="' + l + '">' +
          '<span class="shape">' + SHAPES[l] + '</span>' + esc(q['option_' + l]) + (q.type === 'multi' && on ? ' <span class="tick">✓</span>' : '') +
          '<span class="key-hint" aria-hidden="true">' + keys[i] + '</span></button>'
        );
      }).join('') +
      '</div>' +
      (q.type === 'multi' ? '<button type="button" class="btn submit-multi" data-submit="1"' + (selected.size ? '' : ' disabled') + '>Submit answer <span class="key-hint inline" aria-hidden="true">Enter</span></button>' : '') +
      '<p class="kbd-tip">Tip: press ' + keys.join(', ') + ' on your keyboard' + (q.type === 'multi' ? ', then Enter to submit' : '') + '</p>'
    );
  }

  function questionHead(q) {
    return (
      '<div class="question-text small">' + esc(q.question_text) + '</div>' +
      (q.image_url ? '<img class="question-img" src="' + esc(imgSrc(q.image_url)) + '" alt="">' : '') +
      (q.type === 'multi' ? '<p class="muted-light">Select all that apply, then submit.</p>' : '')
    );
  }

  function isGetReady(state) {
    return state.status === 'question' && !!state.question && state.question.starts_in > 0;
  }

  function screenKey(state) {
    return state.status + ':' + state.current_question_index + ':' + (isGetReady(state) ? 'ready' : '');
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

  function fireBanner(streak) {
    if (streak < 3) return '';
    const tier = fx.streakTier(streak);
    return '<div class="fire-banner tier-' + tier + '">' + fx.flame(tier) + ' On fire! ' + streak + ' in a row</div>';
  }

  function render(state, fresh) {
    const me = state.me || {};
    let html = '';
    let afterRender = null;

    if (state.error || !state.status) {
      app.innerHTML =
        '<div class="big-result wrong">Game not available</div>' +
        '<p class="status-msg">' + esc(state.error || 'Something went wrong.') + '</p>' +
        '<a href="leave.php" class="btn">Join another game</a>';
      return;
    }

    if (state.status === 'lobby') {
      // keep what the player has typed in the nickname box if the screen refreshes meanwhile
      const nickBox = document.getElementById('nick-input');
      const typedNick = nickBox ? nickBox.value : undefined;
      const nickHadFocus = !!nickBox && document.activeElement === nickBox;
      if (nickOpen && nickHadFocus) afterRender = function () { const b = document.getElementById('nick-input'); if (b) { b.focus(); b.setSelectionRange(b.value.length, b.value.length); } };
      html =
        '<div class="me-avatar">' + av(me.avatar, 'xl') + '</div>' +
        '<div class="pin-display"><div class="label">You\'re in!</div><div class="pin-code" style="font-size:1.8rem;">' + esc(me.nickname || '') + '</div></div>' +
        (me.team ? '<p>' + teamChip(me) + '</p>' : '') +
        '<div class="lobby-actions"><button type="button" class="btn btn-ghost" data-act="nick-toggle">' + (nickOpen ? 'Cancel' : 'Change nickname') + '</button> ' +
        '<button type="button" class="btn btn-ghost" data-act="avatar-toggle">' + (avatarOpen ? 'Close' : 'Change avatar') + '</button></div>' +
        (nickOpen
          ? '<form class="nick-form" id="nick-form"><input type="text" id="nick-input" maxlength="30" autocomplete="off" value="' + esc(typedNick !== undefined ? typedNick : (me.nickname || '')) + '" aria-label="Your nickname"><button type="submit" class="btn">Save</button>' +
            (nickError ? '<p class="error-light">' + esc(nickError) + '</p>' : '') + '</form>'
          : '') +
        (avatarOpen ? '<div class="avatar-panel"><div id="avatar-picker"></div></div>' : '') +
        '<p class="status-msg">Waiting for the host to start the game…</p>';
    } else if (isGetReady(state)) {
      html =
        '<div class="get-ready compact"><div class="gr-label">Get ready!</div><div class="gr-num tick" id="gr-num">' + Math.min(3, Math.ceil(state.question.starts_in)) + '</div></div>' +
        '<p class="status-msg">Question ' + (state.current_question_index + 1) + ' of ' + state.total_questions + '</p>';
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
          (mine.is_correct && me.streak >= 3 ? fireBanner(me.streak) : '') +
          (mine.is_correct && me.streak === 2 ? '<div class="streak-line">' + me.streak + ' in a row. Keep it going!</div>' : '') +
          (!mine.is_correct ? '<div class="points-gained">Streak reset</div>' : '');
        if (fresh && mine.is_correct) {
          afterRender = function () {
            const power = Math.min(5, me.streak || 1);
            fx.confetti({ x: 0.5, y: 0.7, count: 70 + power * 25 });
            if (power >= 3) {
              fx.confetti({ x: 0.1, y: 0.85, count: 50 });
              fx.confetti({ x: 0.9, y: 0.85, count: 50 });
            }
          };
        }
      } else {
        html = '<div class="big-result wrong">Time\'s up!</div><div class="points-gained">You didn\'t answer in time.</div>';
      }
      html +=
        '<div class="answer-reveal"><div class="label">Correct answer' + (correct.length > 1 ? 's' : '') + '</div>' + answerText + '</div>' +
        (q.explanation ? '<div class="explain-box"><strong>Why?</strong> ' + esc(q.explanation) + '</div>' : '') +
        '<div class="points-gained" style="margin-top:14px;">Total score: <span id="total-score">' + (me.score || 0) + '</span></div>' +
        rankLine(me) + (me.team ? '<p>' + teamChip(me) + '</p>' : '');
      if (fresh && scoreAtQuestionStart !== null) {
        const prevAfter = afterRender;
        afterRender = function () {
          if (prevAfter) prevAfter();
          fx.countUp(document.getElementById('total-score'), scoreAtQuestionStart, me.score || 0, 900, 500);
        };
      }
    } else if (state.status === 'leaderboard') {
      const players = state.players || [];
      html =
        '<h1>Leaderboard</h1>' + rankLine(me) + fireBanner(me.streak || 0) +
        (state.teams && state.teams.length
          ? '<div class="team-board">' + state.teams.map(function (t, i) {
            return '<div class="team-row team-bg-' + t.team + '" style="--i:' + i + '"><span class="rank">#' + (i + 1) + '</span><strong>Team ' + esc(t.name) + '</strong><span class="team-score">' + t.avg + ' avg</span></div>';
          }).join('') + '</div>'
          : '') +
        '<ul class="leaderboard-list">' +
        players.slice(0, 5).map(function (p, i) {
          return '<li class="' + (p.id === me.id ? 'me' : '') + '" style="--i:' + i + '"><span><span class="rank">#' + p.rank + '</span>' + av(p.avatar, 'sm') + esc(p.nickname) + '</span><span class="lb-score"' + (p.id === me.id ? ' id="my-lb-score"' : '') + '>' + p.score + '</span></li>';
        }).join('') +
        '</ul>' +
        '<p class="status-msg">Waiting for the next question…</p>';
      if (fresh && scoreAtQuestionStart !== null) {
        afterRender = function () {
          const mine = document.getElementById('my-lb-score');
          if (mine) fx.countUp(mine, scoreAtQuestionStart, me.score || 0, 900, 500);
        };
      }
    } else if (state.status === 'ended') {
      const badges = (state.badges && state.badges[me.id]) || [];
      const teamPlace = state.teams && me.team ? state.teams.findIndex(function (t) { return t.team === me.team; }) + 1 : 0;
      html =
        '<div class="me-avatar">' + av(me.avatar, 'lg') + '</div>' +
        '<h1>Game over!</h1>' +
        '<div class="big-result correct">Final score: <span id="final-score">' + (me.score || 0) + '</span></div>' +
        '<div class="points-gained">Final rank: ' + (me.rank ? ordinal(me.rank) : '-') + (me.total_players ? ' of ' + me.total_players : '') + '</div>' +
        (teamPlace ? '<p>' + teamChip(me) + ' finished ' + ordinal(teamPlace) + '</p>' : '') +
        (badges.length ? '<div class="badge-board"><h2>Your badges</h2><div class="badge-row">' + badges.map(function (b) { return '<span class="badge-pill">' + esc(b) + '</span>'; }).join('') + '</div></div>' : '') +
        '<p style="margin-top:28px;"><a href="leave.php" class="btn">Join another game</a></p>' +
        (state.require_id ? '<p><a href="me.php" class="btn btn-ghost">My results</a></p>' : '');
      if (fresh) {
        afterRender = function () {
          fx.countUp(document.getElementById('final-score'), 0, me.score || 0, 1400, 300);
          if (me.rank && me.rank <= 3) fx.rain(3000);
          if (me.rank === 1) fx.fireworks(5);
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
    if (state.status === 'question' && state.question) {
      const bar = document.getElementById('timer-bar');
      if (bar) fx.timerClass(bar, state.question.remaining_seconds, state.question.time_limit_seconds);
    }
    if (afterRender) afterRender();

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
      copy.question.starts_in = copy.question.starts_in > 0 ? 1 : 0;
    }
    return JSON.stringify(copy) + '|' + lockedForQuestion + '|' + notice + '|' + Array.from(selected).join('') + '|' + avatarOpen + '|' + nickOpen + '|' + nickError;
  }

  function playSounds(prev, state) {
    const was = prev ? prev.status : null;
    // The "start" sound marks the moment the countdown ends and the question timer begins.
    if (state.status === 'question' && !isGetReady(state) && (was !== 'question' || isGetReady(prev))) sound.play('start');
    if (state.status === was) return;
    if (state.status === 'reveal' && state.my_answer) sound.play(state.my_answer.is_correct ? 'correct' : 'wrong');
    else if (state.status === 'ended') sound.play('fanfare');
  }

  function poll() {
    return fetch('../api/game_state.php?game=' + encodeURIComponent(gameId))
      .then(function (r) { return r.json(); })
      .then(function (state) {
        if (state.question && lastState && lastState.question && state.question.id !== lastState.question.id) {
          selected = new Set();
          notice = '';
        }
        // Remember my score as the question begins, so the results can count up from it.
        if (state.status === 'question' && (!lastState || lastState.status !== 'question')) scoreAtQuestionStart = (state.me || {}).score || 0;
        const sig = signature(state);
        if (sig !== lastSig) {
          const key = screenKey(state);
          render(state, key !== lastScreenKey);
          lastScreenKey = key;
          lastSig = sig;
        } else {
          const bar = document.getElementById('timer-bar');
          if (bar && state.question) {
            bar.style.width = pct(state.question) + '%';
            fx.timerClass(bar, state.question.remaining_seconds, state.question.time_limit_seconds);
          }
        }
        if (isGetReady(state)) {
          if (!countdownTimer) startCountdown(state.question.starts_in);
        } else if (countdownTimer) {
          clearInterval(countdownTimer);
          countdownTimer = null;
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
    if (e.target.closest('[data-act="nick-toggle"]')) {
      nickOpen = !nickOpen;
      nickError = '';
      lastSig = '';
      if (lastState) render(lastState);
      const box = document.getElementById('nick-input');
      if (box) { box.focus(); box.select(); }
      return;
    }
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

  // Keyboard play for computers: A-D or 1-4 pick an answer (T/F for true/false), Enter submits a multi-select answer.
  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
    const tag = (e.target && e.target.tagName) || '';
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
    if (!lastState || lastState.status !== 'question' || isGetReady(lastState)) return;
    const key = e.key.toLowerCase();
    if (key === 'enter') {
      const submit = app.querySelector('[data-submit]:not([disabled])');
      if (submit && e.target === document.body) { e.preventDefault(); submit.click(); }
      return;
    }
    const map = lastState.question.type === 'tf' ? { t: 'a', f: 'b', '1': 'a', '2': 'b', a: 'a', b: 'b' } : { a: 'a', b: 'b', c: 'c', d: 'd', '1': 'a', '2': 'b', '3': 'c', '4': 'd' };
    const btn = map[key] && app.querySelector('[data-opt="' + map[key] + '"]');
    if (btn) { e.preventDefault(); btn.click(); }
  });

  // Saving a new nickname in the lobby.
  app.addEventListener('submit', function (e) {
    if (e.target.id !== 'nick-form') return;
    e.preventDefault();
    const value = document.getElementById('nick-input').value;
    fetch('../api/player_nickname.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'nickname=' + encodeURIComponent(value),
    })
      .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
      .then(function (res) {
        if (res.ok) { nickOpen = false; nickError = ''; } else { nickError = res.data.error || 'Could not change the nickname.'; }
      })
      .catch(function () { nickError = 'Connection problem. Try again.'; })
      .then(function () { lastSig = ''; return poll(); });
  });

  poll();
  setInterval(poll, 1000);
})();
