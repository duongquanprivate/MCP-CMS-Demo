const nav = document.getElementById('nav');
const onScroll = () => nav.classList.toggle('scrolled', window.scrollY > 40);
onScroll();
addEventListener('scroll', onScroll, { passive: true });
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;

// Hero tile grid (0 = empty, 1 = outlined cell, a letter = photo tile)
const layout = ['000011000','001111010','0111a1111','0111111b1','011111111','0011110c1','000111110'];
const photos = { a: 'assets/tile-1.jpg', b: 'assets/tile-2.jpg', c: 'assets/tile-3.jpg' };
const tilesEl = document.getElementById('tiles');
layout.forEach((row, r) => [...row].forEach((ch, c) => {
  const d = document.createElement('div');
  d.className = 'tile' + (ch === '0' ? ' blank' : '') + (photos[ch] ? ' photo' : '');
  if (photos[ch]) d.style.backgroundImage = `url(${photos[ch]})`;
  d.style.animationDelay = `${(r + c) * 70}ms`;
  tilesEl.appendChild(d);
}));

// Reveal on scroll + count-up
function countUp(el) {
  const end = parseFloat(el.dataset.count), suffix = el.dataset.suffix || '';
  if (reduced) { el.textContent = end + suffix; return; }
  const t0 = performance.now();
  const step = now => {
    const k = Math.min((now - t0) / 1200, 1);
    el.textContent = Math.round(end * (1 - Math.pow(1 - k, 3))) + suffix;
    if (k < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}
const io = new IntersectionObserver(entries => entries.forEach(e => {
  if (!e.isIntersecting) return;
  e.target.classList.add('in');
  e.target.querySelectorAll('[data-count]').forEach(countUp);
  io.unobserve(e.target);
}), { threshold: 0.15 });
document.querySelectorAll('.pcard, .rules li, .boxes, h2, .diamond').forEach(el => { el.classList.add('reveal'); io.observe(el); });

// Industries carousel
const track = document.getElementById('track'), prev = document.getElementById('prev'), next = document.getElementById('next'), dots = document.getElementById('dots');
const cards = [...track.children];
const step = () => cards[0].getBoundingClientRect().width + 12;
const pages = 5;
for (let i = 0; i < pages; i++) dots.appendChild(document.createElement('i'));
function sync() {
  const max = track.scrollWidth - track.clientWidth;
  const p = max > 0 ? Math.round(track.scrollLeft / max * (pages - 1)) : 0;
  [...dots.children].forEach((d, i) => d.classList.toggle('on', i === p));
  prev.disabled = track.scrollLeft <= 2;
  next.disabled = track.scrollLeft >= max - 2;
}
prev.onclick = () => track.scrollBy({ left: -step() * 2, behavior: 'smooth' });
next.onclick = () => track.scrollBy({ left: step() * 2, behavior: 'smooth' });
track.addEventListener('scroll', sync, { passive: true });
sync();

// Wireframe octahedron (rotating, projected to 2D)
const octa = document.getElementById('octa');
const V = [[0,-1.15,0],[0,1.15,0],[-1,0,0],[1,0,0],[0,0,-1],[0,0,1]];
const E = [[0,2],[0,3],[0,4],[0,5],[1,2],[1,3],[1,4],[1,5],[2,4],[4,3],[3,5],[5,2]];
const NS = 'http://www.w3.org/2000/svg';
const lines = E.map(() => octa.appendChild(document.createElementNS(NS, 'line')));
function draw(t) {
  const cy = Math.cos(t), sy = Math.sin(t), tilt = 0.45, ct = Math.cos(tilt), st = Math.sin(tilt);
  const P = V.map(([x, y, z]) => {
    const x1 = x * cy + z * sy, z1 = -x * sy + z * cy;
    const y2 = y * ct - z1 * st;
    return [200 + x1 * 150, 200 + y2 * 150];
  });
  E.forEach(([a, b], i) => { const l = lines[i]; l.setAttribute('x1', P[a][0]); l.setAttribute('y1', P[a][1]); l.setAttribute('x2', P[b][0]); l.setAttribute('y2', P[b][1]); });
}
draw(0.6);
if (!reduced) { const loop = ms => { draw(0.6 + ms / 6000); requestAnimationFrame(loop); }; requestAnimationFrame(loop); }
