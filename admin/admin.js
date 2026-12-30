// Mercury Lines CMS admin: small progressive enhancements, every form also works without JS.
const csrf = document.querySelector('meta[name=csrf]')?.content || '';
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];

// Mobile sidebar
const burger = $('#burger'), side = $('#side');
burger?.addEventListener('click', () => {
  const open = side.classList.toggle('open');
  burger.setAttribute('aria-expanded', String(open));
});
document.addEventListener('click', e => {
  if (side?.classList.contains('open') && !side.contains(e.target) && !burger.contains(e.target)) side.classList.remove('open');
});

// Confirm destructive actions
document.addEventListener('click', e => {
  const b = e.target.closest('[data-confirm]');
  if (b && !confirm(b.dataset.confirm)) e.preventDefault();
});

// Auto-growing textareas
const grow = t => { t.style.height = 'auto'; t.style.height = t.scrollHeight + 2 + 'px'; };
$$('textarea[data-autosize]').forEach(t => { grow(t); t.addEventListener('input', () => grow(t)); });

// Unsaved-changes bar
$$('form[data-dirty-form]').forEach(form => {
  const bar = $('[data-savebar]', form);
  if (!bar) return;
  let dirty = bar.classList.contains('show'), submitting = false;
  const mark = () => { dirty = true; bar.classList.add('show'); };
  form.addEventListener('input', mark);
  form.addEventListener('change', mark);
  form.addEventListener('reset', () => {
    dirty = false; bar.classList.remove('show');
    setTimeout(() => { $$('textarea[data-autosize]', form).forEach(grow); $$('[data-imgfield] input', form).forEach(updatePreview); });
  });
  form.addEventListener('submit', () => { submitting = true; });
  addEventListener('beforeunload', e => { if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; } });
});

// Language tabs in the item editor
const tabs = $$('[data-lang-tab]');
const showLang = l => {
  tabs.forEach(t => t.setAttribute('aria-selected', String(t.dataset.langTab === l)));
  $$('[data-lang-panel]').forEach(p => { p.hidden = p.dataset.langPanel !== l; });
};
tabs.forEach(t => t.addEventListener('click', () => showLang(t.dataset.langTab)));
// A required field in a hidden tab: switch to that tab so the browser can point at it
document.addEventListener('invalid', e => {
  const panel = e.target.closest('[data-lang-panel]');
  if (panel?.hidden) showLang(panel.dataset.langPanel);
}, true);

// Image fields: live preview + media picker
function updatePreview(input) {
  const box = input.closest('[data-imgfield]')?.querySelector('.imgprev');
  if (!box) return;
  const v = input.value.trim();
  box.innerHTML = '';
  if (!v) { box.innerHTML = '<span>Chưa có ảnh</span>'; return; }
  const img = new Image();
  img.alt = '';
  img.src = /^https?:\/\//.test(v) ? v : '/' + v.replace(/^\/+/, '');
  box.append(img);
}
$$('[data-imgfield] input').forEach(i => i.addEventListener('change', () => updatePreview(i)));

const picker = $('#picker');
let pickTarget = null, mediaCache = null;
async function loadMedia(force) {
  if (!mediaCache || force) mediaCache = (await (await fetch('/admin/media/json', { headers: { Accept: 'application/json' } })).json()).media;
  return mediaCache;
}
function renderPicker() {
  const q = $('#pickerQ').value.trim().toLowerCase();
  const grid = $('#pickerGrid');
  grid.innerHTML = '';
  mediaCache.filter(m => !q || m.path.toLowerCase().includes(q)).slice(0, 300).forEach(m => {
    const b = document.createElement('button');
    b.type = 'button';
    const img = new Image(); img.loading = 'lazy'; img.alt = ''; img.src = '/' + m.path;
    const s = document.createElement('span'); s.textContent = m.path.split('/').pop();
    b.title = m.path; b.append(img, s);
    b.addEventListener('click', () => {
      pickTarget.value = m.path;
      pickTarget.dispatchEvent(new Event('change', { bubbles: true }));
      picker.close();
    });
    grid.append(b);
  });
}
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-pick]');
  if (!b) return;
  pickTarget = b.closest('[data-imgfield]').querySelector('input');
  $('#pickerMsg').textContent = 'Đang tải…';
  picker.showModal();
  await loadMedia();
  $('#pickerMsg').textContent = '';
  renderPicker();
});
$('#pickerQ')?.addEventListener('input', renderPicker);

async function upload(file) {
  const fd = new FormData();
  fd.append('file', file);
  fd.append('_csrf', csrf);
  const r = await fetch('/admin/media/upload', { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': csrf } });
  const j = await r.json().catch(() => ({ error: 'Lỗi máy chủ' }));
  if (!r.ok) throw new Error(j.error || 'Tải lên thất bại');
  return j.media;
}
$('#pickerFile')?.addEventListener('change', async e => {
  const f = e.target.files[0];
  if (!f) return;
  $('#pickerMsg').textContent = 'Đang tải ảnh lên…';
  try {
    const m = await upload(f);
    await loadMedia(true);
    $('#pickerMsg').textContent = 'Đã tải lên. Bấm vào ảnh để chọn.';
    $('#pickerQ').value = m.path.split('/').pop();
    renderPicker();
  } catch (err) { $('#pickerMsg').textContent = err.message; }
  e.target.value = '';
});

// Media page: drag & drop + auto submit
$$('[data-autosubmit]').forEach(i => i.addEventListener('change', () => i.form.submit()));
const dz = $('[data-dropzone]');
if (dz) {
  ['dragenter', 'dragover'].forEach(t => dz.addEventListener(t, e => { e.preventDefault(); dz.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(t => dz.addEventListener(t, e => { e.preventDefault(); dz.classList.remove('over'); }));
  dz.addEventListener('drop', async e => {
    const files = [...e.dataTransfer.files];
    for (const f of files) { try { await upload(f); } catch (err) { alert(f.name + ': ' + err.message); } }
    location.reload();
  });
}

// Click to copy
$$('[data-copy]').forEach(i => i.addEventListener('click', async () => {
  i.select();
  try { await navigator.clipboard.writeText(i.value); i.classList.add('copied'); i.title = 'Đã sao chép'; } catch (_) {}
}));

// Drag to reorder collection rows
const table = $('table[data-sortable]');
if (table) {
  const body = $('tbody', table);
  let dragRow = null;
  body.addEventListener('dragstart', e => {
    dragRow = e.target.closest('tr');
    dragRow.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setDragImage(dragRow, 20, 20);
  });
  body.addEventListener('dragover', e => {
    e.preventDefault();
    const over = e.target.closest('tr');
    if (!over || over === dragRow) return;
    const r = over.getBoundingClientRect();
    if (e.clientY > r.top + r.height / 2) over.after(dragRow); else over.before(dragRow);
  });
  body.addEventListener('dragend', async () => {
    dragRow.classList.remove('dragging');
    const order = $$('tr', body).map(tr => tr.dataset.id).join(',');
    const fd = new FormData(); fd.append('order', order); fd.append('_csrf', csrf);
    const r = await fetch(table.dataset.url, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
    if (!r.ok) alert('Không lưu được thứ tự, hãy tải lại trang.');
  });
}
