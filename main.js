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

// ---- Fleet accordion + tabs
document.querySelectorAll('.ship-head').forEach(btn => btn.addEventListener('click', () => {
  const item = btn.closest('.ship');
  const open = item.classList.toggle('open');
  btn.setAttribute('aria-expanded', String(open));
}));
document.querySelectorAll('.tabs2 button').forEach(tab => tab.addEventListener('click', () => {
  document.querySelectorAll('.tabs2 button').forEach(t => t.classList.toggle('on', t === tab));
  document.querySelectorAll('[data-panel]').forEach(p => { p.hidden = p.dataset.panel !== tab.dataset.tab; });
}));

// ---- Team filter + load more
const members = [...document.querySelectorAll('.member')];
if (members.length) {
  const bar = document.getElementById('deptbar'), moreBtn = document.getElementById('moreBtn');
  let dept = 'all', shown = 9;
  const render = () => {
    const list = members.filter(m => dept === 'all' || m.dataset.dept === dept || m.dataset.dept === 'all' && dept === 'all');
    members.forEach(m => { m.hidden = true; });
    list.slice(0, shown).forEach(m => { m.hidden = false; });
    moreBtn.parentElement.hidden = list.length <= shown;
  };
  bar.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    dept = b.dataset.d; shown = 9;
    bar.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    render();
  });
  moreBtn.addEventListener('click', () => { shown += 6; render(); });
  render();
}

// ---- News load more
const posts = [...document.querySelectorAll('.post')];
if (posts.length) {
  let n = 6;
  const btn = document.getElementById('morePosts');
  const r = () => { posts.forEach((p, i) => { p.hidden = i >= n; }); btn.parentElement.hidden = n >= posts.length; };
  btn.addEventListener('click', () => { n += 3; r(); });
  r();
}

// ---- Careers search + load more
const jobs = [...document.querySelectorAll('.job')];
if (jobs.length) {
  const q = document.getElementById('q'), empty = document.getElementById('empty'), btn = document.getElementById('moreJobs');
  let n = 5;
  const r = () => {
    const term = q.value.trim().toLowerCase();
    const hit = jobs.filter(j => j.querySelector('h3').textContent.toLowerCase().includes(term));
    jobs.forEach(j => { j.hidden = true; });
    hit.slice(0, n).forEach(j => { j.hidden = false; });
    empty.hidden = hit.length > 0; btn.parentElement.hidden = hit.length <= n;
  };
  q.addEventListener('input', () => { n = 5; r(); });
  document.getElementById('jobSearch').addEventListener('submit', e => { e.preventDefault(); r(); });
  btn.addEventListener('click', () => { n += 5; r(); });
  r();
}

// ---- Contact form (opens the visitor's mail client; no backend yet)
const cform = document.getElementById('cform');
const T = document.documentElement.lang === 'en'
  ? { invalid: 'Please enter your name, a valid email and a message.', name: 'Name', phone: 'Phone', subject: 'Website enquiry', opening: 'Opening your email app to send the message.' }
  : { invalid: 'Vui lòng nhập họ tên, email hợp lệ và tin nhắn.', name: 'Họ và tên', phone: 'Số điện thoại', subject: 'Liên hệ từ website', opening: 'Đang mở ứng dụng email của bạn để gửi tin nhắn.' };
if (cform) cform.addEventListener('submit', e => {
  e.preventDefault();
  const f = new FormData(cform), st = document.getElementById('cstatus');
  if (!f.get('name').trim() || !f.get('message').trim() || !cform.email.checkValidity() || !f.get('email')) { st.textContent = T.invalid; return; }
  const body = `${T.name}: ${f.get('name')}\nEmail: ${f.get('email')}\n${T.phone}: ${f.get('phone')}\n\n${f.get('message')}`;
  location.href = `mailto:info@mercurylines.com.vn?subject=${encodeURIComponent(f.get('subject') || T.subject)}&body=${encodeURIComponent(body)}`;
  st.textContent = T.opening;
});
