(function () {
  'use strict';

  const KEY = 'qp_sound';
  let enabled = false;
  try { enabled = localStorage.getItem(KEY) === '1'; } catch (e) { /* private mode */ }

  let ctx = null;
  let lobbyTimer = null;
  let button = null;

  function audio() {
    if (!ctx) {
      const Ctor = window.AudioContext || window.webkitAudioContext;
      if (!Ctor) return null;
      ctx = new Ctor();
    }
    if (ctx.state === 'suspended') ctx.resume();
    return ctx;
  }

  function tone(freq, start, duration, type, volume) {
    const a = audio();
    if (!a) return;
    const t = a.currentTime + start;
    const osc = a.createOscillator();
    const gain = a.createGain();
    osc.type = type || 'sine';
    osc.frequency.setValueAtTime(freq, t);
    gain.gain.setValueAtTime(0.0001, t);
    gain.gain.exponentialRampToValueAtTime(volume || 0.12, t + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + duration);
    osc.connect(gain);
    gain.connect(a.destination);
    osc.start(t);
    osc.stop(t + duration + 0.05);
  }

  const sounds = {
    tick: function () { tone(900, 0, 0.07, 'square', 0.05); },
    start: function () { tone(440, 0, 0.12, 'triangle', 0.14); tone(660, 0.12, 0.2, 'triangle', 0.14); },
    correct: function () { [523, 659, 784].forEach(function (f, i) { tone(f, i * 0.1, 0.28, 'triangle', 0.14); }); },
    wrong: function () { tone(220, 0, 0.3, 'sawtooth', 0.08); tone(165, 0.16, 0.4, 'sawtooth', 0.08); },
    reveal: function () { tone(392, 0, 0.15, 'triangle', 0.12); tone(523, 0.15, 0.3, 'triangle', 0.12); },
    count: function () { tone(520, 0, 0.14, 'triangle', 0.12); },
    drumroll: function () { for (let i = 0; i < 26; i++) tone(110 + (i % 2) * 18, i * 0.11, 0.09, 'square', 0.02 + i * 0.0035); },
    fanfare: function () { [523, 523, 523, 659, 784, 1047].forEach(function (f, i) { tone(f, i * 0.14, 0.32, 'square', 0.09); }); },
  };

  function play(name) {
    if (!enabled || !sounds[name]) return;
    try { sounds[name](); } catch (e) { /* audio is optional */ }
  }

  function startLobby() {
    if (!enabled || lobbyTimer) return;
    const notes = [262, 330, 392, 330, 294, 349, 440, 349];
    let i = 0;
    lobbyTimer = setInterval(function () { tone(notes[i % notes.length], 0, 0.4, 'sine', 0.045); i++; }, 480);
  }

  function stopLobby() {
    clearInterval(lobbyTimer);
    lobbyTimer = null;
  }

  function refreshButton() {
    if (!button) return;
    button.setAttribute('aria-pressed', enabled ? 'true' : 'false');
    button.textContent = enabled ? 'Sound on' : 'Sound off';
    button.classList.toggle('on', enabled);
  }

  function setEnabled(value) {
    enabled = value;
    try { localStorage.setItem(KEY, value ? '1' : '0'); } catch (e) { /* ignore */ }
    if (value) { audio(); play('start'); } else stopLobby();
    refreshButton();
  }

  button = document.createElement('button');
  button.type = 'button';
  button.className = 'sound-toggle';
  button.addEventListener('click', function () { setEnabled(!enabled); });
  document.body.appendChild(button);
  refreshButton();

  window.QuizSound = { play: play, startLobby: startLobby, stopLobby: stopLobby, isEnabled: function () { return enabled; } };
})();
