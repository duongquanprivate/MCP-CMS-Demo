const nav = document.getElementById('nav');
const onScroll = () => nav.classList.toggle('scrolled', window.scrollY > 40);
onScroll();
addEventListener('scroll', onScroll, { passive: true });

// Solutions tabs
const content = {
  brokers: ['Win more freight, cover it faster', 'Meridian quotes inbound requests, calls carriers in parallel and books coverage while your reps work the high-value accounts.'],
  carriers: ['Fewer calls, more miles', 'Automate load confirmations, driver check-ins and paperwork chasing so dispatchers focus on the road ahead.'],
  shippers: ['Visibility without the status emails', 'Get proactive ETAs and exception alerts across every lane and provider, without chasing anyone.'],
  '3pl': ['Scale volume, not headcount', 'Handle seasonal peaks and new accounts with an AI team that learns each customer’s rules.']
};
const panel = document.getElementById('panel');
const tabs = document.querySelectorAll('.tabs button');
function show(key) {
  const [title, body] = content[key];
  panel.replaceChildren();
  const h = document.createElement('h3'); h.textContent = title;
  const p = document.createElement('p'); p.textContent = body;
  panel.append(h, p);
  tabs.forEach(t => t.setAttribute('aria-selected', String(t.dataset.tab === key)));
}
tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
show('brokers');

// Reveal on scroll + count-up
const io = new IntersectionObserver(entries => {
  entries.forEach(e => {
    if (!e.isIntersecting) return;
    e.target.classList.add('in');
    e.target.querySelectorAll?.('[data-count]').forEach(countUp);
    io.unobserve(e.target);
  });
}, { threshold: 0.2 });
document.querySelectorAll('.card, .stats, .quote, .checks li, h2').forEach(el => { el.classList.add('reveal'); io.observe(el); });

function countUp(el) {
  const end = parseFloat(el.dataset.count), suffix = el.dataset.suffix || '';
  const dec = String(end).includes('.') ? 1 : 0;
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) { el.textContent = end.toFixed(dec) + suffix; return; }
  const t0 = performance.now();
  const step = now => {
    const k = Math.min((now - t0) / 1200, 1);
    el.textContent = (end * (1 - Math.pow(1 - k, 3))).toFixed(dec) + suffix;
    if (k < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}

// Hero tile grid (0 = empty, 1 = outlined cell, a letter = photo tile)
const layout = [
  '000011000',
  '001111010',
  '0111a1111',
  '0111111b1',
  '011111111',
  '0011110c1',
  '000111110'
];
const photos = { a: 'assets/tile-1.jpg', b: 'assets/tile-2.jpg', c: 'assets/tile-3.jpg' };
const tilesEl = document.getElementById('tiles');
layout.forEach((row, r) => [...row].forEach((ch, c) => {
  const d = document.createElement('div');
  d.className = 'tile' + (ch === '0' ? ' blank' : '') + (photos[ch] ? ' photo' : '');
  if (photos[ch]) d.style.backgroundImage = `url(${photos[ch]})`;
  d.style.animationDelay = `${(r + c) * 70}ms`;
  tilesEl.appendChild(d);
}));
