const header = document.getElementById('header');
const onScroll = () => header.classList.toggle('scrolled', window.scrollY > 20);
onScroll();
addEventListener('scroll', onScroll, { passive: true });

// Mobile menu
const burger = document.getElementById('burger');
const menu = document.getElementById('menu');
burger.addEventListener('click', () => {
  const open = menu.classList.toggle('open');
  burger.setAttribute('aria-expanded', String(open));
});
menu.addEventListener('click', e => {
  if (e.target.tagName === 'A') { menu.classList.remove('open'); burger.setAttribute('aria-expanded', 'false'); }
});

// Services slider
const slides = [...document.querySelectorAll('#slider .slide')];
const dots = [...document.querySelectorAll('#slider .dots button')];
let current = 0, timer;
function go(i) {
  current = (i + slides.length) % slides.length;
  slides.forEach((s, n) => s.classList.toggle('on', n === current));
  dots.forEach((d, n) => d.classList.toggle('on', n === current));
}
function auto() {
  if (slides.length < 2) return; clearInterval(timer); timer = setInterval(() => go(current + 1), 6500); }
dots.forEach((d, n) => d.addEventListener('click', () => { go(n); auto(); }));
auto();

// Reveal on scroll
const io = new IntersectionObserver(entries => entries.forEach(e => {
  if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
}), { threshold: 0.12 });
document.querySelectorAll('.why h2, .features article, .services h2, .slider, .history-card, .partners h2, .logo-grid li, .story-copy, .tl-item, .ceo-in, .feats > div, .svc-block h2, .svc-block .desc').forEach(el => {
  el.classList.add('reveal'); io.observe(el);
});

// Highlight current menu item while scrolling
const links = [...menu.querySelectorAll('a')].filter(a => a.getAttribute('href').startsWith('#') && a.getAttribute('href').length > 1);
const targets = links.map(a => document.querySelector(a.getAttribute('href')));
const spy = new IntersectionObserver(entries => entries.forEach(e => {
  if (!e.isIntersecting) return;
  const i = targets.indexOf(e.target);
  if (i >= 0) links.forEach((a, n) => a.classList.toggle('on', n === i));
}), { rootMargin: '-40% 0px -55% 0px' });
targets.forEach(t => t && spy.observe(t));

// Timeline carousel (About page)
const tlTrack = document.getElementById('tlTrack');
if (tlTrack) {
  const prevB = document.getElementById('tlPrev'), nextB = document.getElementById('tlNext');
  const stepW = () => tlTrack.firstElementChild.getBoundingClientRect().width + 20;
  const upd = () => {
    prevB.disabled = tlTrack.scrollLeft <= 2;
    nextB.disabled = tlTrack.scrollLeft >= tlTrack.scrollWidth - tlTrack.clientWidth - 2;
  };
  prevB.onclick = () => tlTrack.scrollBy({ left: -stepW() * 2 });
  nextB.onclick = () => tlTrack.scrollBy({ left: stepW() * 2 });
  tlTrack.addEventListener('scroll', upd, { passive: true });
  upd();
}
