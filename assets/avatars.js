(function () {
  'use strict';

  const INK = '#2b2140';
  const r1 = function (n) { return Math.round(n * 10) / 10; };

  const eye = function (x, y, r) { r = r || 3; return '<circle cx="' + x + '" cy="' + y + '" r="' + r + '" fill="' + INK + '"/><circle cx="' + r1(x + r * 0.32) + '" cy="' + r1(y - r * 0.36) + '" r="' + r1(r * 0.36) + '" fill="#fff"/>'; };
  const eyes = function (y, dx, r) { y = y || 36; dx = dx || 8; return eye(32 - dx, y, r) + eye(32 + dx, y, r); };
  const cheek = function (x, y) { return '<ellipse cx="' + x + '" cy="' + y + '" rx="3.6" ry="2.3" fill="#ff7f9d" opacity=".5"/>'; };
  const cheeks = function (y, dx) { y = y || 43; dx = dx || 12; return cheek(32 - dx, y) + cheek(32 + dx, y); };
  const smile = function (y, w) { y = y || 45; w = w || 4; return '<path d="M' + (32 - w) + ' ' + y + ' Q32 ' + (y + 4) + ' ' + (32 + w) + ' ' + y + '" fill="none" stroke="' + INK + '" stroke-width="1.8" stroke-linecap="round"/>'; };
  const head = function (c, r, cy, cx) { return '<circle cx="' + (cx || 32) + '" cy="' + (cy || 37) + '" r="' + (r || 19) + '" fill="' + c + '"/>'; };
  const dnose = function (y) { return '<ellipse cx="32" cy="' + (y || 41) + '" rx="3" ry="2.2" fill="' + INK + '"/>'; };
  const mouthY = function (y) { y = y || 42; return '<path d="M32 ' + y + ' v2.5 M32 ' + (y + 2.5) + ' q-3 3 -6 0.5 M32 ' + (y + 2.5) + ' q3 3 6 0.5" fill="none" stroke="' + INK + '" stroke-width="1.6" stroke-linecap="round"/>'; };
  const whiteEye = function (x, y, r) { r = r || 5; return '<circle cx="' + x + '" cy="' + y + '" r="' + r + '" fill="#fff"/><circle cx="' + r1(x + 0.4) + '" cy="' + r1(y + 0.4) + '" r="' + r1(r * 0.52) + '" fill="' + INK + '"/><circle cx="' + r1(x + 1.4) + '" cy="' + r1(y - 0.9) + '" r="' + r1(r * 0.2) + '" fill="#fff"/>'; };

  const A = {
    cat: ['#ffe9d6', '<path d="M14 30 L15 9 L29 21Z" fill="#f59e42"/><path d="M50 30 L49 9 L35 21Z" fill="#f59e42"/><path d="M17.5 25 L18 14.5 L25 21Z" fill="#ffb3c1"/><path d="M46.5 25 L46 14.5 L39 21Z" fill="#ffb3c1"/>' + head('#f59e42') + '<path d="M32 19 v5 M26 20.5 l1 4 M38 20.5 l-1 4" stroke="#d9771e" stroke-width="2" stroke-linecap="round"/>' + eyes() + cheeks() + '<ellipse cx="32" cy="41" rx="2" ry="1.5" fill="#ff7a9a"/>' + mouthY(42.5) + '<path d="M11 38 h8 M11 42.5 l8 -1.5 M53 38 h-8 M53 42.5 l-8 -1.5" stroke="' + INK + '" stroke-width="1" opacity=".45"/>'],
    dog: ['#e8f1ff', '<ellipse cx="14" cy="34" rx="7" ry="13" fill="#8b5a2b" transform="rotate(14 14 34)"/><ellipse cx="50" cy="34" rx="7" ry="13" fill="#8b5a2b" transform="rotate(-14 50 34)"/>' + head('#d9a066') + '<circle cx="41" cy="34" r="6.5" fill="#8b5a2b" opacity=".85"/><ellipse cx="32" cy="43.5" rx="10.5" ry="8" fill="#f6dcb8"/>' + eyes(35.5, 8.5) + '<ellipse cx="32" cy="39.8" rx="3.8" ry="2.7" fill="' + INK + '"/><path d="M32 42 v3 M32 45 q-3 3 -6 0 M32 45 q3 3 6 0" fill="none" stroke="' + INK + '" stroke-width="1.5" stroke-linecap="round"/><path d="M30 47 q2 5 4 0z" fill="#ff7a9a"/>' + cheeks(42, 15)],
    panda: ['#e6f7ec', '<circle cx="15.5" cy="19" r="7.5" fill="' + INK + '"/><circle cx="48.5" cy="19" r="7.5" fill="' + INK + '"/>' + head('#ffffff') + '<circle cx="32" cy="37" r="19" fill="none" stroke="#e5e7eb" stroke-width="1"/><ellipse cx="23.5" cy="35" rx="5" ry="6.6" fill="' + INK + '" transform="rotate(22 23.5 35)"/><ellipse cx="40.5" cy="35" rx="5" ry="6.6" fill="' + INK + '" transform="rotate(-22 40.5 35)"/><circle cx="24" cy="34.5" r="2.3" fill="#fff"/><circle cx="24.4" cy="34.8" r="1.1" fill="' + INK + '"/><circle cx="40" cy="34.5" r="2.3" fill="#fff"/><circle cx="39.6" cy="34.8" r="1.1" fill="' + INK + '"/>' + dnose(42.5) + smile(46, 3.5) + cheeks(45, 14)],
    bunny: ['#fde8f1', '<ellipse cx="22" cy="14" rx="6" ry="14" fill="#fff" stroke="#f1d6df" stroke-width="1"/><ellipse cx="22" cy="15" rx="3" ry="9" fill="#ffc0cf"/><ellipse cx="42" cy="14" rx="6" ry="14" fill="#fff" stroke="#f1d6df" stroke-width="1"/><ellipse cx="42" cy="15" rx="3" ry="9" fill="#ffc0cf"/>' + head('#ffffff', 19, 39) + '<circle cx="32" cy="39" r="19" fill="none" stroke="#f1d6df" stroke-width="1"/>' + eyes(38) + cheeks(45) + '<ellipse cx="32" cy="42.5" rx="2.2" ry="1.7" fill="#ff7a9a"/><path d="M32 44 v2 M32 46 q-3 2.5 -5 0 M32 46 q3 2.5 5 0" fill="none" stroke="' + INK + '" stroke-width="1.4" stroke-linecap="round"/><rect x="30" y="47" width="4" height="4.4" rx="1" fill="#fff" stroke="#e2c5cf" stroke-width=".8"/>'],
    fox: ['#fff0dc', '<path d="M12 30 L14 8 L29 20Z" fill="#f2711c"/><path d="M52 30 L50 8 L35 20Z" fill="#f2711c"/><path d="M15 24 L15.5 13 L23 20Z" fill="#2b2140"/><path d="M49 24 L48.5 13 L41 20Z" fill="#2b2140"/>' + head('#f2711c') + '<path d="M13 40 Q32 64 51 40 Q42 49 32 49 Q22 49 13 40Z" fill="#fff"/>' + eyes(35, 8.5) + '<ellipse cx="32" cy="43" rx="3" ry="2.2" fill="' + INK + '"/>' + cheeks(40, 15)],
    bear: ['#f4e6da', '<circle cx="15" cy="20" r="8" fill="#9a6a45"/><circle cx="49" cy="20" r="8" fill="#9a6a45"/><circle cx="15" cy="20" r="4.2" fill="#d9b08c"/><circle cx="49" cy="20" r="4.2" fill="#d9b08c"/>' + head('#b07a50') + '<ellipse cx="32" cy="44" rx="9.5" ry="7.5" fill="#e9c9a3"/>' + eyes(35.5, 8.5) + dnose(41.5) + '<path d="M32 43.5 v2 M32 45.5 q-2.5 2.5 -5 0.5 M32 45.5 q2.5 2.5 5 0.5" fill="none" stroke="' + INK + '" stroke-width="1.5" stroke-linecap="round"/>' + cheeks(42, 15)],
    frog: ['#e4f8e0', '<ellipse cx="32" cy="39" rx="22" ry="18" fill="#6fd25f"/><circle cx="21" cy="21" r="8.5" fill="#6fd25f"/><circle cx="43" cy="21" r="8.5" fill="#6fd25f"/>' + whiteEye(21, 21, 5.3) + whiteEye(43, 21, 5.3) + '<circle cx="29" cy="37" r=".9" fill="#2f8f2f"/><circle cx="35" cy="37" r=".9" fill="#2f8f2f"/><path d="M18 43 Q32 55 46 43" fill="none" stroke="' + INK + '" stroke-width="2" stroke-linecap="round"/>' + cheeks(44, 16)],
    owl: ['#efe6ff', '<path d="M14 24 L12 8 L26 17Z" fill="#8a5a3c"/><path d="M50 24 L52 8 L38 17Z" fill="#8a5a3c"/><ellipse cx="32" cy="38" rx="20" ry="19" fill="#a86f4a"/><ellipse cx="32" cy="46" rx="10" ry="9" fill="#e8c9a0"/>' + whiteEye(23, 34, 8) + whiteEye(41, 34, 8) + '<path d="M28.5 40 h7 l-3.5 6z" fill="#ffa21f"/>' + cheeks(46, 15)],
    penguin: ['#e0f1ff', '<circle cx="32" cy="37" r="20" fill="#2f3550"/><ellipse cx="32" cy="42" rx="14" ry="15" fill="#fff"/>' + eyes(35, 7.5, 2.8) + '<path d="M27.5 40 h9 l-4.5 6z" fill="#ffa21f"/>' + cheeks(43, 12) + '<ellipse cx="22" cy="57" rx="5" ry="2.4" fill="#ffa21f"/><ellipse cx="42" cy="57" rx="5" ry="2.4" fill="#ffa21f"/>'],
    koala: ['#e9edf3', '<circle cx="13" cy="22" r="10.5" fill="#a8b0bd"/><circle cx="51" cy="22" r="10.5" fill="#a8b0bd"/><circle cx="13" cy="22" r="6" fill="#eceff4"/><circle cx="51" cy="22" r="6" fill="#eceff4"/>' + head('#bcc3ce') + eyes(34, 9, 2.6) + '<ellipse cx="32" cy="40" rx="5.2" ry="7" fill="' + INK + '"/><ellipse cx="30.4" cy="37.5" rx="1.3" ry="1.8" fill="#fff" opacity=".35"/>' + '<path d="M26 49 Q32 54 38 49" fill="none" stroke="' + INK + '" stroke-width="1.6" stroke-linecap="round"/>' + cheeks(44, 15)],
    lion: ['#fff3cf', '<circle cx="32" cy="35" r="26" fill="#e0861a"/><circle cx="32" cy="35" r="21" fill="#f0a02f"/><circle cx="17" cy="21" r="5" fill="#ffcd5e"/><circle cx="47" cy="21" r="5" fill="#ffcd5e"/>' + head('#ffcd5e', 17, 38) + '<ellipse cx="32" cy="43.5" rx="9" ry="7" fill="#ffe7a8"/>' + eyes(36, 7.5) + '<path d="M29.5 40 h5 l-2.5 3z" fill="#8b4a1b"/>' + '<path d="M32 43 v2 M32 45 q-3 3 -5 0.5 M32 45 q3 3 5 0.5" fill="none" stroke="' + INK + '" stroke-width="1.5" stroke-linecap="round"/>' + cheeks(42, 13)],
    pig: ['#ffe4ec', '<path d="M15 27 L11 10 L28 19Z" fill="#ff8fa9"/><path d="M49 27 L53 10 L36 19Z" fill="#ff8fa9"/>' + head('#ffb3c6') + eyes(34.5, 9) + '<ellipse cx="32" cy="43" rx="9" ry="6.6" fill="#ff8fa9"/><ellipse cx="28.8" cy="43" rx="1.6" ry="2.4" fill="#c0476a"/><ellipse cx="35.2" cy="43" rx="1.6" ry="2.4" fill="#c0476a"/>' + cheeks(42, 16)],
    chick: ['#fff6c8', '<path d="M32 15 q-3 -8 -7 -9 q1 6 4 10 M32 15 q1 -8 6 -10 q-1 6 -4 10" fill="#ffc83a"/>' + head('#ffd84d', 20) + eyes(35.5, 9) + '<path d="M28.5 40 q3.5 -2.4 7 0 q-3.5 5 -7 0z" fill="#ff9a1f"/>' + cheeks(43, 14) + '<path d="M13 40 q-5 4 -2 9 M51 40 q5 4 2 9" fill="none" stroke="#ffc83a" stroke-width="4" stroke-linecap="round"/>'],
    monkey: ['#f6e9dc', '<circle cx="12" cy="36" r="7.5" fill="#8a5a3c"/><circle cx="52" cy="36" r="7.5" fill="#8a5a3c"/><circle cx="12" cy="36" r="4" fill="#f5d0a9"/><circle cx="52" cy="36" r="4" fill="#f5d0a9"/>' + head('#9a6642', 20) + '<path d="M32 29 C26 25 16 29 18 39 C19 47 27 51 32 51 C37 51 45 47 46 39 C48 29 38 25 32 29Z" fill="#f5d0a9"/>' + eyes(36, 6.5, 2.6) + '<ellipse cx="30" cy="42" rx="1" ry="1.3" fill="' + INK + '"/><ellipse cx="34" cy="42" rx="1" ry="1.3" fill="' + INK + '"/>' + smile(45.5, 4.5) + cheeks(44, 13)],
    unicorn: ['#f3e8ff', '<circle cx="13" cy="33" r="7" fill="#ff7eb6"/><circle cx="12" cy="43" r="6" fill="#7cc7ff"/><circle cx="16" cy="22" r="6" fill="#ffd166"/><path d="M32 3 L27.5 21 L36.5 21Z" fill="#ffd166"/><path d="M30.5 10 l3 1.4 M29.5 15 l5 2" stroke="#f59e0b" stroke-width="1.2"/><path d="M17 27 L16 14 L27 21Z" fill="#fff"/><path d="M47 27 L48 14 L37 21Z" fill="#fff"/>' + head('#ffffff', 19, 38) + '<circle cx="32" cy="38" r="19" fill="none" stroke="#e9d5ff" stroke-width="1"/>' + eyes(37, 8.5) + cheeks(44, 13) + '<ellipse cx="29" cy="44.5" rx=".9" ry="1.2" fill="#d6a6d6"/><ellipse cx="35" cy="44.5" rx=".9" ry="1.2" fill="#d6a6d6"/>' + smile(47, 3.5)],
    dino: ['#e2f8e8', '<path d="M18 22 l-3 -10 l8 5z M28 17 l0 -11 l7 9z M40 18 l3 -10 l6 10z" fill="#3fae6a"/>' + head('#58cc84', 20) + eyes(34.5, 9) + '<ellipse cx="29" cy="42" rx="1" ry="1.3" fill="#2f8f55"/><ellipse cx="35" cy="42" rx="1" ry="1.3" fill="#2f8f55"/><path d="M25 46 Q32 52 39 46" fill="none" stroke="' + INK + '" stroke-width="1.8" stroke-linecap="round"/><path d="M28 48 l1.4 -2.2 l1.4 2.2z M33.2 48.6 l1.4 -2.4 l1.4 2.2z" fill="#fff"/>' + cheeks(43, 14)],
    robot: ['#e7ecf5', '<line x1="32" y1="8" x2="32" y2="20" stroke="#7b88a3" stroke-width="2.5" stroke-linecap="round"/><circle cx="32" cy="8" r="4" fill="#ff5d73"/><rect x="11" y="20" width="42" height="35" rx="10" fill="#b9c5d9"/><circle cx="9" cy="38" r="3.4" fill="#7b88a3"/><circle cx="55" cy="38" r="3.4" fill="#7b88a3"/><rect x="17" y="27" width="30" height="17" rx="7" fill="#26324a"/><rect x="20.5" y="31" width="8" height="8" rx="3" fill="#4be0ff"/><rect x="35.5" y="31" width="8" height="8" rx="3" fill="#4be0ff"/><circle cx="25" cy="33.2" r="1.3" fill="#fff"/><circle cx="40" cy="33.2" r="1.3" fill="#fff"/><path d="M24 49.5 h16" stroke="#26324a" stroke-width="2.4" stroke-linecap="round"/><path d="M28 47.8 v3.4 M32 47.8 v3.4 M36 47.8 v3.4" stroke="#26324a" stroke-width="1.2"/>'],
    alien: ['#efe6ff', '<line x1="22" y1="14" x2="18" y2="6" stroke="#8b5cf6" stroke-width="2.2" stroke-linecap="round"/><circle cx="17.5" cy="5.5" r="3" fill="#ffd166"/><line x1="42" y1="14" x2="46" y2="6" stroke="#8b5cf6" stroke-width="2.2" stroke-linecap="round"/><circle cx="46.5" cy="5.5" r="3" fill="#ffd166"/><ellipse cx="32" cy="36" rx="19" ry="21" fill="#a78bfa"/><ellipse cx="23" cy="35" rx="6" ry="8.2" fill="' + INK + '" transform="rotate(18 23 35)"/><ellipse cx="41" cy="35" rx="6" ry="8.2" fill="' + INK + '" transform="rotate(-18 41 35)"/><circle cx="21.5" cy="32" r="2" fill="#fff"/><circle cx="39.5" cy="32" r="2" fill="#fff"/><path d="M28 48 Q32 51 36 48" fill="none" stroke="' + INK + '" stroke-width="1.6" stroke-linecap="round"/>' + cheek(15, 45) + cheek(49, 45)],
    ghost: ['#e9e7ff', '<path d="M13 55 V35 A19 19 0 0 1 51 35 V55 L45 50 L38.5 55 L32 50 L25.5 55 L19 50Z" fill="#ffffff" stroke="#dcd7f5" stroke-width="1.2"/>' + eyes(35, 7.5, 3.2) + '<ellipse cx="32" cy="44" rx="3" ry="3.6" fill="' + INK + '"/>' + cheeks(42, 13)],
    hamster: ['#fff0e0', '<circle cx="15" cy="21" r="6.5" fill="#f2b98a"/><circle cx="49" cy="21" r="6.5" fill="#f2b98a"/><circle cx="15" cy="21" r="3.4" fill="#ffc9d6"/><circle cx="49" cy="21" r="3.4" fill="#ffc9d6"/><ellipse cx="32" cy="39" rx="22" ry="18" fill="#f9d2a8"/><path d="M32 22 q-5 4 -3 10 q3 -2 3 -10 M32 22 q5 4 3 10 q-3 -2 -3 -10" fill="#f2b98a"/><ellipse cx="18" cy="44" rx="7" ry="6" fill="#ffe3c7"/><ellipse cx="46" cy="44" rx="7" ry="6" fill="#ffe3c7"/>' + eyes(37, 8.5, 2.7) + '<ellipse cx="32" cy="42" rx="2" ry="1.5" fill="#ff7a9a"/><path d="M32 43.5 v1.5 M32 45 q-2.5 2.5 -5 0.5 M32 45 q2.5 2.5 5 0.5" fill="none" stroke="' + INK + '" stroke-width="1.4" stroke-linecap="round"/><rect x="30" y="46.5" width="4" height="4" rx="1" fill="#fff" stroke="#e8d5c0" stroke-width=".8"/>' + cheeks(44, 16)],
    octopus: ['#f1e4ff', '<path d="M12 44 Q8 56 16 58 Q20 58 19 52 Q22 58 27 56 Q30 55 29 50 Q32 57 37 55 Q40 54 39 50 Q43 58 48 56 Q56 54 52 44Z" fill="#b66dff"/><circle cx="32" cy="32" r="20" fill="#c58bff"/><circle cx="22" cy="21" r="2.2" fill="#e3c4ff"/><circle cx="43" cy="22" r="1.6" fill="#e3c4ff"/>' + eyes(33, 8, 3.2) + cheeks(40, 13) + smile(41.5, 4)],
    whale: ['#e0f3ff', '<path d="M32 12 q-4 -6 -9 -6 M32 12 q4 -6 9 -6 M32 12 v-7" fill="none" stroke="#9fd3ff" stroke-width="2.4" stroke-linecap="round"/><circle cx="32" cy="38" r="20" fill="#4aa3ff"/><path d="M13 44 Q32 62 51 44 Q51 54 32 56 Q13 54 13 44Z" fill="#cde8ff"/>' + eyes(35, 9, 3) + cheeks(42, 15) + smile(44, 4.5) + '<path d="M50 34 q9 -3 9 -12 q-7 2 -11 8z" fill="#4aa3ff"/>'],
    tiger: ['#fff0dc', '<circle cx="15" cy="20" r="7.5" fill="#f59e2a"/><circle cx="49" cy="20" r="7.5" fill="#f59e2a"/><circle cx="15" cy="20" r="3.8" fill="#ffe0b8"/><circle cx="49" cy="20" r="3.8" fill="#ffe0b8"/>' + head('#f59e2a') + '<path d="M32 19 v6 M25 20.5 l1.6 4.4 M39 20.5 l-1.6 4.4 M14 36 l5 1.2 M14 42 l5 -1 M50 36 l-5 1.2 M50 42 l-5 -1" stroke="#7a3a0e" stroke-width="2.2" stroke-linecap="round"/><ellipse cx="32" cy="44" rx="9.5" ry="7.5" fill="#fff4e0"/>' + eyes(35.5, 8) + '<path d="M29.5 40.5 h5 l-2.5 3z" fill="#ff6b8b"/>' + '<path d="M32 43.5 v2 M32 45.5 q-3 3 -5 0.5 M32 45.5 q3 3 5 0.5" fill="none" stroke="' + INK + '" stroke-width="1.5" stroke-linecap="round"/>'],
    sheep: ['#eaf3ea', '<circle cx="18" cy="26" r="9" fill="#fff" stroke="#e5e7eb"/><circle cx="46" cy="26" r="9" fill="#fff" stroke="#e5e7eb"/><circle cx="25" cy="17" r="9" fill="#fff" stroke="#e5e7eb"/><circle cx="39" cy="17" r="9" fill="#fff" stroke="#e5e7eb"/><circle cx="12" cy="38" r="8" fill="#fff" stroke="#e5e7eb"/><circle cx="52" cy="38" r="8" fill="#fff" stroke="#e5e7eb"/><circle cx="32" cy="22" r="10" fill="#fff"/><ellipse cx="14" cy="36" rx="5" ry="3" fill="#6b6478" transform="rotate(-25 14 36)"/><ellipse cx="50" cy="36" rx="5" ry="3" fill="#6b6478" transform="rotate(25 50 36)"/><ellipse cx="32" cy="39" rx="14.5" ry="17" fill="#6b6478"/>' + eye(25.5, 37, 2.8).replace(INK, '#fff') + eye(38.5, 37, 2.8).replace(INK, '#fff') + '<ellipse cx="32" cy="44" rx="3" ry="2.2" fill="#ffb3c1"/>' + '<path d="M28 48 Q32 51 36 48" fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round"/>' + cheeks(44, 10)],
  };

  const KEYS = Object.keys(A);

  function svg(key, size) {
    const a = A[key] || A[KEYS[0]];
    return (
      '<svg class="avatar-svg" viewBox="0 0 64 64" width="' + (size || 40) + '" height="' + (size || 40) + '" role="img" aria-label="' + (A[key] ? key : KEYS[0]) + ' avatar">' +
      '<circle cx="32" cy="32" r="32" fill="' + a[0] + '"/>' + a[1] + '</svg>'
    );
  }

  /** Wrapper element markup, sized by CSS class (xs, sm, md, lg, xl). */
  function html(key, size) {
    return '<span class="av av-' + (size || 'sm') + '">' + svg(key, 64) + '</span>';
  }

  function hydrate(root) {
    (root || document).querySelectorAll('[data-avatar]').forEach(function (el) {
      if (el.dataset.done === el.dataset.avatar) return;
      el.innerHTML = svg(el.dataset.avatar, 64);
      el.dataset.done = el.dataset.avatar;
    });
  }

  /** A grid of avatars to choose from. onChange(key) fires when one is clicked. */
  function picker(container, selected, onChange) {
    container.classList.add('avatar-grid');
    container.setAttribute('role', 'radiogroup');
    container.innerHTML = KEYS.map(function (k) {
      return '<button type="button" class="avatar-choice' + (k === selected ? ' selected' : '') + '" data-key="' + k + '" role="radio" aria-checked="' + (k === selected) + '" title="' + k + '">' + svg(k, 64) + '</button>';
    }).join('');
    container.addEventListener('click', function (e) {
      const b = e.target.closest('.avatar-choice');
      if (!b) return;
      container.querySelectorAll('.avatar-choice').forEach(function (x) { x.classList.toggle('selected', x === b); x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      if (onChange) onChange(b.dataset.key);
    });
  }

  function random() {
    return KEYS[Math.floor(Math.random() * KEYS.length)];
  }

  window.QuizAvatars = { keys: KEYS, svg: svg, html: html, hydrate: hydrate, picker: picker, random: random };
  document.addEventListener('DOMContentLoaded', function () { hydrate(document); });
})();
