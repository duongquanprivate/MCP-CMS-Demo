// Visual builder shell: owns the list of unsaved edits, saves them, and hosts the media picker.
// The page itself runs in the iframe (builder-frame.js) and talks to this file with postMessage.
(() => {
  const $ = s => document.querySelector(s);
  const frame = $('#bbFrame'), status = $('#bbStatus'), saveBtn = $('#bbSave'), discardBtn = $('#bbDiscard');
  let { slug, lang } = document.body.dataset;
  const pending = new Map(); // edit id -> { kind: 'field'|'item', ... }
  let saving = false;

  const say = (msg, cls = '') => { status.textContent = msg; status.className = 'bb-status ' + cls; };
  const refresh = () => {
    saveBtn.disabled = discardBtn.disabled = !pending.size || saving;
    if (pending.size) say(`${pending.size} thay đổi chưa lưu`, 'dirty');
  };
  const toFrame = msg => frame.contentWindow?.postMessage({ src: 'cms-builder', ...msg }, location.origin);
  const go = (s, l) => {
    if (pending.size && !confirm('Bạn có thay đổi chưa lưu. Bỏ các thay đổi này?')) return false;
    pending.clear();
    location.href = `/admin/builder/${s}?lang=${l}`;
    return true;
  };

  async function save() {
    if (!pending.size || saving) return;
    saving = true; saveBtn.disabled = discardBtn.disabled = true; say('Đang lưu…');
    const body = { slug, lang, fields: {}, items: [] };
    for (const p of pending.values()) {
      if (p.kind === 'field') body.fields[p.key] = p.value;
      else body.items.push({ c: p.c, id: p.id, field: p.field, value: p.value });
    }
    try {
      const r = await fetch('/admin/builder/save', {
        method: 'POST', body: JSON.stringify(body),
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': document.querySelector('meta[name=csrf]').content },
      });
      const j = await r.json().catch(() => ({ error: 'Lỗi máy chủ' }));
      if (!r.ok) throw new Error(j.error || 'Không lưu được');
      pending.clear();
      saving = false; refresh();
      say(`Đã lưu ${j.saved} thay đổi`, 'ok');
    } catch (err) {
      saving = false; refresh();
      say(err.message, 'err');
    }
  }

  // Image picker: reuse the picker in admin.js through a hidden image field.
  const pickInput = $('#bbPickInput');
  let pickId = null;
  pickInput.addEventListener('change', () => { if (pickId) toFrame({ type: 'image-picked', id: pickId, path: pickInput.value }); pickId = null; });

  addEventListener('message', e => {
    if (e.origin !== location.origin || e.source !== frame.contentWindow || e.data?.src !== 'cms-frame') return;
    const m = e.data;
    if (m.type === 'change') { pending.set(m.id, m.edit); refresh(); }
    else if (m.type === 'pick-image') { pickId = m.id; $('#bbPickBtn').click(); }
    else if (m.type === 'save') save();
  });
  saveBtn.addEventListener('click', save);
  discardBtn.addEventListener('click', () => {
    if (!confirm('Huỷ mọi thay đổi chưa lưu trên trang này?')) return;
    pending.clear(); say('');
    frame.contentWindow.location.reload();
  });
  $('#bbPage').addEventListener('change', e => { if (!go(e.target.value, lang)) e.target.value = slug; });
  document.querySelectorAll('[data-lang]').forEach(b => b.addEventListener('click', () => { if (b.dataset.lang !== lang) go(slug, b.dataset.lang); }));
  document.querySelectorAll('[data-w]').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('[data-w]').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
    frame.style.width = b.dataset.w;
    $('.bb-stage').classList.toggle('narrow', b.dataset.w !== '100%');
  }));
  addEventListener('keydown', e => { if ((e.metaKey || e.ctrlKey) && e.key === 's') { e.preventDefault(); save(); } });
  addEventListener('beforeunload', e => { if (pending.size) { e.preventDefault(); e.returnValue = ''; } });
})();
