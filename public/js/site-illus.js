/* Illustrations Duo Import : isométrie calculée, volumes à trois tons, palette du logo uniquement.
   Usage : <div data-art="hero"></div> */
(function () {
  /* ---------- Palette (ardoise et turquoise du logo) ---------- */
  const AMBER = '#f2b441', CORAL = '#e4694a', INK = '#17232e', TEAL = '#9fd0d2', DEEP = '#17656c', WHITE = '#ffffff';
  const T = {
    white: { t: '#ffffff', l: '#e3eef0', r: '#c3d6da' },
    mist:  { t: '#e8f4f5', l: '#cbe3e5', r: '#aaced1' },
    teal:  { t: '#c2e4e5', l: '#9fd0d2', r: '#74b3b7' },
    mid:   { t: '#5fa5aa', l: '#438d93', r: '#2f747a' },
    deep:  { t: '#2a7a81', l: '#17656c', r: '#104b51' },
    slate: { t: '#4d6676', l: '#344b5b', r: '#22323f' },
    ink:   { t: '#2c4050', l: '#1d2c38', r: '#121c25' },
    sea:   { t: '#1d6068', l: '#144a51', r: '#0e383e' },
    amber: { t: '#ffd47a', l: '#f2b441', r: '#d29522' },
    coral: { t: '#f49a80', l: '#e4694a', r: '#c04e31' }
  };

  /* ---------- Projection ---------- */
  const K = 0.866;
  let OX = 0, OY = 0;
  const xy = (x, y, z = 0) => [+(OX + (x - y) * K).toFixed(2), +(OY + (x + y) / 2 - z).toFixed(2)];
  const poly = (pts, fill, extra = '') => `<polygon points="${pts.map(p => xy(...p).join(',')).join(' ')}" fill="${fill}" ${extra}/>`;
  const line = (a, b, col, w = 1.5, extra = '') => { const [p, q] = xy(...a), [r, s] = xy(...b); return `<line x1="${p}" y1="${q}" x2="${r}" y2="${s}" stroke="${col}" stroke-width="${w}" stroke-linecap="round" ${extra}/>`; };
  /* Faces en dégradé doux : lumière en haut, ombre vers le sol */
  const grads = new Set();
  const G = c => { grads.add(c); return `url(#g${c.slice(1)})`; };
  const tint = (c, k) => '#' + [1, 3, 5].map(i => { const v = parseInt(c.substr(i, 2), 16); return Math.round(k > 0 ? v + (255 - v) * k : v * (1 + k)).toString(16).padStart(2, '0'); }).join('');
  /* Pavé : dessus, face gauche (y max), face droite (x max) */
  const box = (x, y, z, w, d, h, c) =>
    poly([[x, y + d, z], [x + w, y + d, z], [x + w, y + d, z + h], [x, y + d, z + h]], G(c.l)) +
    poly([[x + w, y, z], [x + w, y + d, z], [x + w, y + d, z + h], [x + w, y, z + h]], G(c.r)) +
    poly([[x, y, z + h], [x + w, y, z + h], [x + w, y + d, z + h], [x, y + d, z + h]], G(c.t));
  /* Dessin 2D posé sur une face : u vers la droite, v vers le bas */
  const onLeft = (x, y, z, inner) => { const [X, Y] = xy(x, y, z); return `<g transform="matrix(${K} .5 0 1 ${X} ${Y})">${inner}</g>`; };
  const onRight = (x, y, z, inner) => { const [X, Y] = xy(x, y, z); return `<g transform="matrix(${K} -.5 0 1 ${X} ${Y})">${inner}</g>`; };
  const onTop = (x, y, z, inner) => { const [X, Y] = xy(x, y, z); return `<g transform="matrix(${K} .5 ${-K} .5 ${X} ${Y})">${inner}</g>`; };
  const rect = (x, y, w, h, f, rx = 0, extra = '') => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${rx}" fill="${f}" ${extra}/>`;
  const dot = (x, y, r, f, extra = '') => `<circle cx="${x}" cy="${y}" r="${r}" fill="${f}" ${extra}/>`;
  const stroke = (d, col, w = 2, extra = '') => `<path d="${d}" fill="none" stroke="${col}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" ${extra}/>`;
  const g = (cls, inner, extra = '') => `<g class="${cls}" ${extra}>${inner}</g>`;
  const shadow = (x, y, z, w, d, o = .16) => poly([[x + 4, y + 4, z], [x + w + 12, y + 4, z], [x + w + 12, y + d + 8, z], [x + 4, y + d + 8, z]], INK, `opacity="${o}"`);

  /* ---------- Objets ---------- */
  const parcel = (x, y, z, w = 30, d = 30, h = 24, c = T.white, tape = AMBER) =>
    box(x, y, z, w, d, h, c) +
    poly([[x + w * .4, y, z + h], [x + w * .6, y, z + h], [x + w * .6, y + d, z + h], [x + w * .4, y + d, z + h]], tape) +
    poly([[x + w * .4, y + d, z + h], [x + w * .6, y + d, z + h], [x + w * .6, y + d, z + h * .55], [x + w * .4, y + d, z + h * .55]], tape);

  /* Conteneur long le long de y : nervures sur la grande face, portes en bout */
  const container = (x, y, z, c, w = 22, d = 50, h = 22) => {
    let s = box(x, y, z, w, d, h, c);
    for (let k = 1; k < 9; k++) s += line([x + w, y + d * k / 9, z + 3], [x + w, y + d * k / 9, z + h - 3], c.l, 1.4);
    s += line([x + w / 2, y + d, z + 3], [x + w / 2, y + d, z + h - 3], c.r, 1.4);
    s += line([x + w * .3, y + d, z + 6], [x + w * .3, y + d, z + h - 8], c.t, 1.2) + line([x + w * .7, y + d, z + 6], [x + w * .7, y + d, z + h - 8], c.t, 1.2);
    return s;
  };

  /* Toit à deux pans, faîtage le long de x */
  const gable = (x, y, z, w, d, h, c) =>
    poly([[x, y, z], [x + w, y, z], [x + w, y + d / 2, z + h], [x, y + d / 2, z + h]], c.r) +
    poly([[x + w, y, z], [x + w, y + d, z], [x + w, y + d / 2, z + h]], T.white.r) +
    poly([[x, y + d, z], [x + w, y + d, z], [x + w, y + d / 2, z + h], [x, y + d / 2, z + h]], c.l) +
    line([x, y + d / 2, z + h], [x + w, y + d / 2, z + h], c.t, 2);

  const warehouse = (x, y, z, w = 62, d = 48, h = 34) =>
    shadow(x, y, z, w, d) + box(x, y, z, w, d, h, T.white) +
    onLeft(x, y + d, z + h, rect(8, h - 24, 20, 24, DEEP, 1) + [0, 1, 2, 3].map(i => rect(9, h - 21 + i * 5.5, 18, 1.2, TEAL)).join('') + rect(36, h - 22, 18, 9, TEAL, 1)) +
    onRight(x + w, y + d, z + h, rect(10, 10, 10, 9, TEAL, 1) + rect(28, 10, 10, 9, TEAL, 1)) +
    gable(x - 3, y - 3, z + h, w + 6, d + 6, 20, T.deep);

  const house = (x, y, z) =>
    shadow(x, y, z, 40, 36) + box(x, y, z, 40, 36, 28, T.white) +
    onLeft(x, y + 36, z + 28, rect(14, 10, 12, 18, DEEP, 1) + dot(23, 20, 1.2, TEAL)) +
    onRight(x + 40, y + 36, z + 28, rect(10, 8, 14, 11, TEAL, 1) + stroke('M17 8V19M10 13.5H24', WHITE, 1.2)) +
    gable(x - 3, y - 3, z + 28, 46, 42, 17, T.coral);

  const crane = (x, y, z, h = 108) => {
    let s = '';
    s += box(x - 4, y - 4, z, 32, 16, 5, T.ink);
    s += box(x, y, z + 5, 5, 5, h, T.slate) + box(x + 20, y, z + 5, 5, 5, h, T.slate);
    for (let k = 0; k < 4; k++) s += line([x + 5, y + 5, z + 12 + k * 24], [x + 20, y + 5, z + 34 + k * 24], '#52697a', 1.6);
    s += box(x - 14, y - 2, z + h + 5, 96, 9, 8, T.amber);
    s += box(x - 14, y - 2, z + h + 13, 16, 9, 9, T.slate);
    s += g('sway-load', line([x + 68, y + 3, z + h + 5], [x + 68, y + 3, z + h - 30], INK, 1.2) + container(x + 60, y - 14, z + h - 48, T.coral, 15, 32, 16));
    return s;
  };

  const ravinala = (x, y, z, s = 1) => {
    const [X, Y] = xy(x, y, z);
    const leaf = (a, f) => `<g transform="rotate(${a})"><path d="M0 0C-7-10-10-30-1-50C8-32 7-10 0 0Z" fill="${f}"/><path d="M0-4L-1-44" stroke="#c2e4e5" stroke-width=".9" fill="none"/></g>`;
    return `<g transform="translate(${X} ${Y}) scale(${s})">
      <path d="M-3.5 0L-2-34H2L3.5 0Z" fill="#344b5b"/>
      <g transform="translate(0 -32)"><g class="sway">${[-80, -56, -33, -11, 11, 33, 56, 80].map((a, i) => leaf(a, i % 2 ? '#2a7a81' : '#5fa5aa')).join('')}</g></g></g>`;
  };

  const pin = (x, y, z, c = CORAL, s = 1) => {
    const [X, Y] = xy(x, y, z);
    return `<ellipse cx="${X}" cy="${Y}" rx="${9 * s}" ry="${4 * s}" fill="${INK}" opacity=".22"/>` +
      `<g transform="translate(${X} ${Y - 3}) scale(${s})"><g class="float"><path d="M0 0C-5-10-14-17-14-27a14 14 0 1 1 28 0C14-17 5-10 0 0Z" fill="${c}" stroke="${WHITE}" stroke-width="2"/>${dot(0, -27, 5, WHITE)}</g></g>`;
  };

  const badge = (X, Y, inner, r = 17, f = DEEP, cls = 'float') => `<g transform="translate(${X} ${Y})"><g class="${cls}">${dot(0, 0, r, f, `stroke="${WHITE}" stroke-width="2.5"`)}${inner}</g></g>`;
  const tick = (X, Y) => badge(X, Y, stroke('M-7 0l5 5 9-10', WHITE, 3));
  const coins = (x, y, z, n) => {
    let s = '';
    for (let k = 0; k < n; k++) {
      const [X, Y] = xy(x, y, z + k * 5);
      s += `<ellipse cx="${X}" cy="${Y}" rx="12" ry="6" fill="#d29522"/><ellipse cx="${X}" cy="${Y - 4}" rx="12" ry="6" fill="${AMBER}" stroke="#d29522" stroke-width="1"/>`;
    }
    return s;
  };

  /* Cargo orienté le long de y, proue vers y petit (haut droite) */
  const ship = (x, y, z, s = 1) => {
    const W = 50 * s, L = 150 * s, H = 17 * s;
    const hull = zz => [[x, y + 26 * s, zz], [x + W / 2, y, zz], [x + W, y + 26 * s, zz], [x + W, y + L, zz], [x, y + L, zz]];
    let out = poly([[x + 4, y + 20, z], [x + W + 16, y + 34, z], [x + W + 16, y + L + 12, z], [x + 4, y + L + 12, z]], INK, 'opacity=".22"');
    out += poly([[x, y + L, z], [x + W, y + L, z], [x + W, y + L, z + H], [x, y + L, z + H]], T.ink.l);
    out += poly([[x + W, y + 26 * s, z], [x + W, y + L, z], [x + W, y + L, z + H], [x + W, y + 26 * s, z + H]], T.ink.r);
    out += poly([[x + W / 2, y, z], [x + W, y + 26 * s, z], [x + W, y + 26 * s, z + H], [x + W / 2, y, z + H]], T.ink.t);
    out += line([x + W, y + 26 * s, z + 5 * s], [x + W, y + L, z + 5 * s], TEAL, 2.5 * s) + line([x + W / 2, y, z + 5 * s], [x + W, y + 26 * s, z + 5 * s], TEAL, 2.5 * s);
    out += poly(hull(z + H), '#c3d6da');
    const cw = 20 * s, cl = 34 * s, ch = 14 * s, zz = z + H;
    const tones = [[T.coral, T.white, T.deep], [T.amber, T.teal, T.coral]];
    for (let row = 0; row < 3; row++) for (let col = 0; col < 2; col++) out += container(x + 3 * s + col * 23 * s, y + 28 * s + row * 30 * s, zz, tones[col][row], cw, 28 * s, ch);
    out += container(x + 3 * s, y + 58 * s, zz + ch, T.amber, cw, 28 * s, ch) + container(x + 26 * s, y + 28 * s, zz + ch, T.mid, cw, 28 * s, ch);
    /* passerelle à la poupe */
    out += box(x + 8 * s, y + L - 28 * s, zz, W - 16 * s, 18 * s, 34 * s, T.white);
    out += onRight(x + W - 8 * s, y + L - 10 * s, zz + 34 * s, [0, 1, 2].map(i => rect(2 * s + i * 5.5 * s, 4 * s, 3.5 * s, 5 * s, DEEP)).join(''));
    out += onLeft(x + 8 * s, y + L - 10 * s, zz + 34 * s, [0, 1, 2, 3].map(i => rect(3 * s + i * 8 * s, 4 * s, 5 * s, 5 * s, DEEP)).join(''));
    out += box(x + 18 * s, y + L - 24 * s, zz + 34 * s, 14 * s, 9 * s, 12 * s, T.deep);
    return out;
  };

  /* Avion à l'horizontale, nez vers y petit */
  const plane = (x, y, z) => {
    const P = (pts, f) => poly(pts.map(([u, v, h = 0]) => [x + u, y + v, z + h]), f);
    return P([[-4, 20], [-42, 40], [-42, 47], [-4, 38]], '#cbe3e5') +
      P([[0, 58], [-18, 70], [-18, 74], [0, 70]], '#cbe3e5') +
      box(x - 5, y + 4, z - 5, 10, 68, 9, T.white) +
      P([[-5, 4, 4], [0, -10, 0], [5, 4, 4]], WHITE) + P([[5, 4, 4], [0, -10, 0], [5, 4, -5]], '#c3d6da') +
      P([[5, 20], [44, 40], [44, 47], [5, 38]], WHITE) +
      P([[5, 58], [20, 70], [20, 74], [5, 70]], WHITE) +
      poly([[x, y + 56, z + 4], [x, y + 72, z + 4], [x, y + 76, z + 26], [x, y + 68, z + 26]], CORAL) +
      line([x + 5.2, y + 8, z], [x + 5.2, y + 54, z], DEEP, 1.4, 'stroke-dasharray="1.5 4"');
  };

  /* ---------- Cadres ---------- */
  const svg = (w, h, body, label) => `<svg class="art" viewBox="0 0 ${w} ${h}" role="img" aria-label="${label}">${body}</svg>`;
  /* Vignette : un même socle isométrique pour toutes, objets posés à z = 0 */
  const spot = (draw, label, floor = T.mist) => {
    OX = 120; OY = 72;
    return svg(240, 200, `<ellipse cx="120" cy="184" rx="96" ry="13" fill="#101b24" opacity=".13" style="filter:blur(7px)"/>` + box(0, 0, -12, 110, 110, 12, floor) + draw(), label);
  };

  const ART = {
    hero: () => {
      OX = 320; OY = 232;
      let s = box(0, 0, -26, 300, 300, 26, T.sea);
      /* vaguelettes */
      [[40, 60], [90, 30], [250, 190], [200, 250], [130, 270], [270, 140], [60, 120], [180, 60], [230, 270]].forEach(([a, b], i) => {
        s += g('wavelet', line([a, b, 0], [a + 16, b, 0], TEAL, 1.6) + line([a + 4, b + 9, 0], [a + 12, b + 9, 0], TEAL, 1.6), `style="animation-delay:${-i * .45}s"`);
      });
      /* Madagascar, au fond à droite */
      s += box(186, 8, 0, 108, 104, 13, T.teal);
      s += house(206, 22, 13) + ravinala(278, 30, 13, 1.05) + parcel(204, 82, 13, 18, 18, 15) + parcel(228, 86, 13, 15, 15, 12, T.teal, AMBER);
      s += pin(272, 88, 13, CORAL, 1.05);
      /* route et sillage */
      s += g('wake', line([139, 236, 0], [139, 290, 0], WHITE, 2, 'class="march" stroke-dasharray="6 12"') + line([189, 236, 0], [189, 276, 0], WHITE, 2, 'class="march" stroke-dasharray="6 12"'));
      s += g('bob', ship(139, 82, 0));
      /* Chine, au premier plan à gauche */
      s += box(6, 168, 0, 110, 126, 15, T.white);
      s += warehouse(24, 176, 15) + crane(16, 262, 15, 66) + container(84, 238, 15, T.deep, 20, 42, 19) + container(84, 238, 34, T.amber, 20, 42, 19) + parcel(62, 276, 15, 17, 17, 14, T.teal, AMBER);
      /* route aérienne, parallèle à l'axe isométrique */
      s += stroke('M76 244L452 27', TEAL, 1.8, 'class="march" stroke-dasharray="2 9" opacity=".8"');
      OX = 0; OY = 0;
      s += `<g class="fly"><g transform="translate(0 0)">${plane(0, -35, 0)}</g></g>`;
      return svg(640, 572, s, __t('Un cargo et un avion relient un entrepôt en Chine à Madagascar'));
    },

    ask: () => spot(() => shadow(20, 40, 0, 46, 8) + box(20, 40, 0, 46, 8, 84, T.ink) +
      onLeft(20, 48, 84, rect(4, 7, 38, 70, WHITE, 3) + rect(9, 13, 28, 28, '#d9eeef', 3) + rect(16, 23, 14, 13, DEEP, 1) + rect(21, 23, 4, 6, TEAL) + rect(9, 46, 28, 3, '#aaced1', 1.5) + rect(9, 53, 20, 3, '#aaced1', 1.5) + rect(9, 63, 28, 9, CORAL, 4.5)) +
      parcel(72, 62, 0, 28, 28, 22, T.teal, AMBER) +
      badge(178, 52, rect(-9, -5, 18, 13, WHITE, 2.5) + rect(-4, -8, 8, 4, WHITE, 1) + dot(0, 1.5, 3.8, CORAL), 17, CORAL), __t('Envoyer une photo depuis son téléphone')),

    quote: () => spot(() => shadow(24, 40, 0, 62, 6) + box(24, 40, 0, 62, 6, 82, T.white) +
      onLeft(24, 46, 82, rect(8, 9, 26, 6, CORAL, 2) + [25, 35, 45, 55].map((v, i) => rect(8, v, 46 - (i % 2) * 12, 3.5, '#aaced1', 1.7)).join('') + rect(32, 66, 22, 8, AMBER, 3)) +
      coins(92, 66, 0, 5) + coins(72, 88, 0, 3) + tick(180, 62), __t('Un devis validé')),

    buy: () => spot(() => warehouse(14, 14, 0) + parcel(82, 30, 0, 24, 24, 20) + parcel(78, 62, 0, 28, 28, 24, T.teal, AMBER) + parcel(46, 78, 0, 24, 24, 18) + g('float', parcel(82, 66, 30, 20, 20, 16)), __t('Achat chez le fournisseur')),

    sail: () => spot(() => [[12, 22], [16, 80], [88, 14], [90, 96]].map(([a, b], i) => g('wavelet', line([a, b, 0], [a + 14, b, 0], TEAL, 1.6), `style="animation-delay:${-i * .7}s"`)).join('') +
      g('bob', ship(40, 10, 0, .66)), 'Cargo en mer', T.sea),

    home: () => spot(() => house(24, 18, 0) + ravinala(92, 20, 0, .95) + parcel(44, 70, 0, 30, 28, 22, T.teal, AMBER) + parcel(80, 78, 0, 20, 20, 15) + tick(186, 50), __t('Colis livré à la maison')),

    inspect: () => spot(() => shadow(26, 30, 0, 56, 56) + parcel(26, 30, 0, 56, 56, 44) +
      `<g transform="translate(150 82)"><g class="float">${stroke('M19 19L40 40', INK, 10)}${dot(0, 0, 26, TEAL, `fill-opacity=".55" stroke="${INK}" stroke-width="6"`)}${stroke('M-14-6a16 16 0 0 1 12-10', WHITE, 3)}</g></g>` + tick(56, 62), __t('Contrôle d’un colis')),

    scale: () => spot(() => shadow(20, 26, 0, 70, 66) + box(20, 26, 0, 70, 66, 14, T.slate) + box(26, 32, 14, 58, 54, 5, T.teal) +
      onLeft(20, 92, 14, rect(22, 3, 28, 8, '#9fd0d2', 2)) + parcel(34, 38, 19, 42, 42, 34) + coins(98, 40, 0, 4) + coins(92, 80, 0, 2), __t('Colis pesé sur une balance')),

    mail: () => spot(() => shadow(16, 44, 0, 80, 8) + box(16, 44, 0, 80, 8, 56, T.white) +
      onLeft(16, 52, 56, stroke('M5 6L40 33L75 6', DEEP, 2.5) + stroke('M5 50L28 27M75 50L52 27', '#aaced1', 2)) + parcel(74, 72, 0, 22, 22, 18, T.teal, AMBER) +
      badge(176, 56, stroke('M-7-4H7M-7 2H3', WHITE, 2.6)), 'Message'),

    story: () => spot(() => shadow(16, 18, 0, 66, 56) + box(16, 18, 0, 66, 56, 42, T.white) +
      onLeft(16, 74, 42, rect(7, 16, 17, 26, DEEP, 1) + rect(31, 17, 29, 17, TEAL, 1)) +
      onRight(82, 74, 42, rect(9, 16, 38, 17, TEAL, 1)) +
      box(14, 16, 42, 70, 60, 7, T.amber) +
      [0, 1, 2, 3, 4].map(i => poly([[16 + i * 13.2, 74, 44], [29.2 + i * 13.2, 74, 44], [29.2 + i * 13.2, 88, 33], [16 + i * 13.2, 88, 33]], i % 2 ? WHITE : CORAL)).join('') +
      parcel(90, 66, 0, 18, 18, 15) + ravinala(98, 24, 0, .8), __t('La boutique des débuts')),

    pinroute: () => spot(() => line([20, 88, 0], [20, 52, 0], DEEP, 2.5, 'class="march" stroke-dasharray="4 7"') + line([20, 52, 0], [82, 52, 0], DEEP, 2.5, 'class="march" stroke-dasharray="4 7"') + line([82, 52, 0], [82, 20, 0], DEEP, 2.5, 'class="march" stroke-dasharray="4 7"') +
      parcel(40, 38, 0, 28, 28, 22) + pin(20, 90, 0, '#344b5b') + pin(82, 18, 0, CORAL, 1.15), __t('Suivi d’un colis')),

    account: () => spot(() => shadow(20, 46, 0, 70, 6) + box(20, 46, 0, 70, 6, 78, T.white) +
      onLeft(20, 52, 78, rect(0, 0, 70, 16, CORAL) + dot(35, 33, 11, '#344b5b') + `<path d="M17 63c0-24 36-24 36 0Z" fill="${TEAL}"/>` + rect(17, 68, 36, 4, '#aaced1', 2)) +
      tick(180, 118), __t('Compte client')),

    shirt: () => spot(() => {
      const tee = c => `<path d="M8 2L1 7L-4 18L3 21V46H23V21L30 18L25 7L18 2C17 9 9 9 8 2Z" fill="${c}"/>` + stroke('M13-6V2', INK, 1.5);
      return box(10, 52, 0, 4, 4, 76, T.slate) + box(96, 52, 0, 4, 4, 76, T.slate) + box(10, 52, 76, 90, 4, 4, T.slate) +
        onLeft(18, 55, 70, tee('#9fd0d2')) + onLeft(44, 55, 70, tee('#e4694a')) + onLeft(70, 55, 70, tee('#f2b441')) + parcel(64, 82, 0, 20, 20, 15, T.teal, AMBER);
    }, 'Mode'),

    sofa: () => spot(() => shadow(16, 34, 0, 80, 40) + box(16, 30, 0, 80, 14, 44, T.deep) + box(16, 44, 0, 10, 36, 30, T.mid) + box(26, 44, 8, 60, 36, 14, T.amber) + box(86, 44, 0, 10, 36, 30, T.mid) +
      line([56, 44, 22.5], [56, 80, 22.5], '#74b3b7', 1.5) + ravinala(100, 14, 0, .7), 'Maison'),

    audio: () => spot(() => shadow(18, 30, 0, 34, 34) + box(18, 30, 0, 34, 34, 70, T.slate) +
      onLeft(18, 64, 70, dot(17, 18, 7, AMBER) + dot(17, 18, 3, INK) + dot(17, 47, 13, CORAL) + dot(17, 47, 7, INK)) +
      shadow(66, 56, 0, 24, 8) + box(66, 56, 0, 30, 7, 56, T.ink) + onLeft(66, 63, 56, rect(3, 4, 24, 47, '#9fd0d2', 3) + stroke('M9 30v8M15 22v24M21 28v12', INK, 2.5)), 'Électronique'),

    bear: () => spot(() => {
      const cube = (x, y, z, c, mark) => box(x, y, z, 32, 32, 32, c) + onLeft(x, y + 32, z + 32, mark);
      return shadow(24, 36, 0, 70, 36) + cube(24, 40, 0, T.coral, dot(16, 16, 8, WHITE)) + cube(60, 40, 0, T.deep, `<path d="M16 7L25 24H7Z" fill="${WHITE}"/>`) + g('float', cube(42, 40, 34, T.amber, rect(9, 9, 14, 14, DEEP, 2)));
    }, __t('Famille et enfants'))
  };

  document.querySelectorAll('[data-art]').forEach(el => { const a = ART[el.dataset.art]; if (a) el.innerHTML = a(); });
  document.body.insertAdjacentHTML('beforeend', `<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>${[...grads].map(c =>
    `<linearGradient id="g${c.slice(1)}" x1="0" y1="0" x2=".35" y2="1"><stop offset="0" stop-color="${tint(c, .09)}"/><stop offset="1" stop-color="${tint(c, -.09)}"/></linearGradient>`).join('')}</defs></svg>`);
})();
