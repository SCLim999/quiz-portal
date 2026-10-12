/* Shared visual effects for the host and player screens. Everything here is optional decoration. */
(function () {
  'use strict';

  const COLORS = ['#fde047', '#f97316', '#ef4444', '#22c55e', '#38bdf8', '#a78bfa', '#f472b6', '#ffffff'];
  let canvas = null;
  let ctx = null;
  let parts = [];
  let raf = 0;
  let last = 0;

  function reduced() {
    try { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) { return false; }
  }

  function resize() {
    if (!canvas) return;
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
  }

  function ensureCanvas() {
    if (canvas) return;
    canvas = document.createElement('canvas');
    canvas.className = 'fx-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);
    ctx = canvas.getContext('2d');
    resize();
    window.addEventListener('resize', resize);
  }

  function rand(min, max) { return min + Math.random() * (max - min); }

  function tick(ts) {
    const dt = Math.min(0.05, (ts - last) / 1000 || 0.016);
    last = ts;
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    parts = parts.filter(function (p) { return p.life > 0 && p.y < canvas.height + 40; });
    parts.forEach(function (p) {
      p.vy += p.g * dt;
      p.vx *= Math.pow(p.drag, dt * 60);
      p.vy *= Math.pow(p.drag, dt * 60);
      p.x += p.vx * dt;
      p.y += p.vy * dt;
      p.rot += p.vr * dt;
      p.life -= dt;
      ctx.globalAlpha = Math.max(0, Math.min(1, p.life / 0.6));
      ctx.fillStyle = p.color;
      if (p.spark) {
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
        ctx.fill();
      } else {
        ctx.save();
        ctx.translate(p.x, p.y);
        ctx.rotate(p.rot);
        ctx.fillRect(-p.size / 2, -p.size / 3, p.size, p.size * 0.6);
        ctx.restore();
      }
    });
    ctx.globalAlpha = 1;
    if (parts.length) {
      raf = requestAnimationFrame(tick);
    } else {
      raf = 0;
      window.removeEventListener('resize', resize);
      canvas.remove();
      canvas = null;
      ctx = null;
    }
  }

  function start() {
    if (!raf) {
      last = performance.now();
      raf = requestAnimationFrame(tick);
    }
  }

  /** Paper confetti shot upwards from a point (x, y are fractions of the screen). */
  function confetti(opts) {
    if (reduced()) return;
    opts = opts || {};
    ensureCanvas();
    const x = (opts.x == null ? 0.5 : opts.x) * canvas.width;
    const y = (opts.y == null ? 0.65 : opts.y) * canvas.height;
    const count = opts.count || 90;
    const power = opts.power || 900;
    for (let i = 0; i < count; i++) {
      const angle = -Math.PI / 2 + rand(-0.75, 0.75);
      const speed = rand(0.35, 1) * power;
      parts.push({
        x: x, y: y, vx: Math.cos(angle) * speed, vy: Math.sin(angle) * speed, g: 1100, drag: 0.985,
        rot: rand(0, 6.28), vr: rand(-9, 9), size: rand(8, 14), life: rand(1.6, 2.6),
        color: COLORS[Math.floor(Math.random() * COLORS.length)], spark: false,
      });
    }
    start();
  }

  /** Confetti falling from the top of the screen for a few seconds. */
  function rain(ms) {
    if (reduced()) return;
    const end = performance.now() + (ms || 2500);
    (function drop() {
      if (performance.now() > end) return;
      ensureCanvas();
      for (let i = 0; i < 6; i++) {
        parts.push({
          x: rand(0, canvas.width), y: -12, vx: rand(-60, 60), vy: rand(80, 220), g: 260, drag: 0.995,
          rot: rand(0, 6.28), vr: rand(-6, 6), size: rand(8, 13), life: rand(3, 4.5),
          color: COLORS[Math.floor(Math.random() * COLORS.length)], spark: false,
        });
      }
      start();
      setTimeout(drop, 90);
    })();
  }

  function firework(x, y) {
    ensureCanvas();
    const cx = x * canvas.width;
    const cy = y * canvas.height;
    const color = COLORS[Math.floor(Math.random() * (COLORS.length - 1))];
    for (let i = 0; i < 64; i++) {
      const angle = (i / 64) * Math.PI * 2 + rand(-0.05, 0.05);
      const speed = rand(120, 380);
      parts.push({
        x: cx, y: cy, vx: Math.cos(angle) * speed, vy: Math.sin(angle) * speed, g: 240, drag: 0.975,
        rot: 0, vr: 0, size: rand(2, 3.6), life: rand(0.9, 1.4), color: Math.random() < 0.25 ? '#ffffff' : color, spark: true,
      });
    }
    start();
  }

  /** A few firework bursts one after another. */
  function fireworks(count) {
    if (reduced()) return;
    for (let i = 0; i < (count || 5); i++) {
      setTimeout(function () { firework(rand(0.15, 0.85), rand(0.15, 0.5)); }, i * 380);
    }
  }

  /** Counts a number up (or down) inside an element. */
  function countUp(el, from, to, ms, delay) {
    if (!el) return;
    if (reduced() || from === to || isNaN(from)) { el.textContent = to; return; }
    el.textContent = from;
    const begin = performance.now() + (delay || 0);
    (function step(now) {
      const t = Math.max(0, Math.min(1, (now - begin) / (ms || 900)));
      const eased = 1 - Math.pow(1 - t, 3);
      el.textContent = Math.round(from + (to - from) * eased);
      if (t < 1) requestAnimationFrame(step);
    })(performance.now());
  }

  /** Timer bar colour: white, then yellow, then red and pulsing for the last seconds. */
  function timerClass(bar, remaining, limit) {
    if (!bar) return;
    const frac = limit > 0 ? remaining / limit : 1;
    const danger = remaining <= 5 || frac <= 0.2;
    bar.classList.toggle('danger', danger);
    bar.classList.toggle('warn', !danger && frac <= 0.5);
    bar.classList.toggle('pulse', remaining <= 5 && remaining > 0);
  }

  function streakTier(n) { return n >= 10 ? 3 : n >= 5 ? 2 : n >= 3 ? 1 : 0; }

  /** Small flame icon. */
  function flame(tier) {
    return (
      '<svg class="flame flame-t' + (tier || 1) + '" viewBox="0 0 24 24" aria-hidden="true">' +
      '<path class="flame-out" d="M12 1.5c.9 3.6 5.2 5.9 5.2 11a5.2 5.2 0 0 1-10.4 0c0-2.2 1-3.9 2.3-5 .1 1.6.8 2.6 1.8 3C10.4 7.9 10.7 4.4 12 1.5z"/>' +
      '<path class="flame-in" d="M12 11c.4 1.5 2.3 2.4 2.3 4.4a2.3 2.3 0 0 1-4.6 0c0-1 .5-1.6 1-2.1.1.6.4 1 .8 1.2C11.4 13.4 11.6 12.2 12 11z"/>' +
      '</svg>'
    );
  }

  window.QuizFX = {
    reduced: reduced, confetti: confetti, rain: rain, fireworks: fireworks, countUp: countUp,
    timerClass: timerClass, streakTier: streakTier, flame: flame,
  };
})();
