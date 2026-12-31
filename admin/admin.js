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
      if (typeof pickTarget === 'function') pickTarget(m.path);
      else { pickTarget.value = m.path; pickTarget.dispatchEvent(new Event('change', { bubbles: true })); }
      picker.close();
    });
    grid.append(b);
  });
}
async function openPicker(target) {
  pickTarget = target;
  $('#pickerMsg').textContent = 'Đang tải…';
  picker.showModal();
  await loadMedia();
  $('#pickerMsg').textContent = '';
  renderPicker();
}
document.addEventListener('click', e => {
  const b = e.target.closest('[data-pick]');
  if (b) openPicker(b.closest('[data-imgfield]').querySelector('input'));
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

// Character counters (SEO fields) + live Google preview
$$('[data-count]').forEach(el => {
  const max = +el.dataset.count, out = document.createElement('small');
  out.className = 'counter';
  el.after(out);
  const upd = () => {
    const n = el.value.length;
    out.textContent = n + ' / ' + max;
    out.classList.toggle('over', n > max);
    const pv = el.dataset.previewSrc && document.querySelector(`[data-preview="${el.dataset.previewSrc}"]`);
    if (pv) pv.textContent = el.value;
  };
  el.addEventListener('input', upd);
  upd();
});

// Rich text editor (contenteditable + toolbar). The textarea stays the form field; the server sanitizes the HTML.
const RTE_BUTTONS = [
  ['block', null], ['|'],
  ['bold', 'B', 'Đậm (Ctrl+B)'], ['italic', 'I', 'Nghiêng (Ctrl+I)'], ['underline', 'U', 'Gạch chân (Ctrl+U)'], ['|'],
  ['link', '🔗', 'Chèn liên kết'], ['insertUnorderedList', '•', 'Danh sách'], ['insertOrderedList', '1.', 'Danh sách đánh số'],
  ['quote', '❝', 'Trích dẫn'], ['image', '🖼', 'Chèn ảnh từ thư viện'], ['hr', '—', 'Đường kẻ'], ['|'],
  ['removeFormat', '⨯', 'Xoá định dạng'], ['source', '</>', 'Xem / sửa mã HTML'],
];
$$('textarea[data-richtext]').forEach(ta => {
  const wrap = document.createElement('div');
  wrap.className = 'rte';
  const bar = document.createElement('div');
  bar.className = 'rte-bar';
  bar.setAttribute('role', 'toolbar');
  const ed = document.createElement('div');
  ed.className = 'rte-body prose-admin';
  ed.contentEditable = 'true';
  ed.setAttribute('role', 'textbox');
  ed.setAttribute('aria-multiline', 'true');
  if (ta.getAttribute('aria-labelledby')) ed.setAttribute('aria-labelledby', ta.getAttribute('aria-labelledby'));
  ed.lang = ta.lang;
  ed.innerHTML = ta.value;
  let sourceMode = false;
  const sync = () => { if (!sourceMode) { ta.value = ed.innerHTML; ta.dispatchEvent(new Event('input', { bubbles: true })); } };
  const exec = (cmd, val = null) => { ed.focus(); document.execCommand(cmd, false, val); sync(); refresh(); };
  let saved = null;
  const saveSel = () => { const s = getSelection(); if (s.rangeCount && ed.contains(s.anchorNode)) saved = s.getRangeAt(0).cloneRange(); };
  const restoreSel = () => { if (saved) { const s = getSelection(); s.removeAllRanges(); s.addRange(saved); } };
  const select = document.createElement('select');
  select.setAttribute('aria-label', 'Kiểu đoạn');
  [['p', 'Đoạn văn'], ['h2', 'Tiêu đề 2'], ['h3', 'Tiêu đề 3'], ['h4', 'Tiêu đề 4']].forEach(([v, l]) => select.add(new Option(l, v)));
  select.addEventListener('change', () => exec('formatBlock', '<' + select.value + '>'));
  const btns = {};
  RTE_BUTTONS.forEach(([cmd, label, title]) => {
    if (cmd === '|') { const s = document.createElement('span'); s.className = 'rte-sep'; bar.append(s); return; }
    if (cmd === 'block') { bar.append(select); return; }
    const b = document.createElement('button');
    b.type = 'button'; b.textContent = label; b.title = title; b.setAttribute('aria-label', title); b.dataset.cmd = cmd;
    b.addEventListener('mousedown', e => e.preventDefault());
    b.addEventListener('click', () => {
      if (cmd === 'source') {
        sourceMode = !sourceMode;
        if (sourceMode) { ta.value = ed.innerHTML; } else { ed.innerHTML = ta.value; sync(); }
        wrap.classList.toggle('source', sourceMode);
        b.setAttribute('aria-pressed', String(sourceMode));
        if (sourceMode) { grow(ta); ta.focus(); }
        return;
      }
      if (sourceMode) return;
      if (cmd === 'link') {
        saveSel();
        const url = prompt('Địa chỉ liên kết (https://…, /trang.html, mailto:…). Để trống để bỏ liên kết:', 'https://');
        restoreSel();
        if (url === null) return;
        if (!url.trim() || url.trim() === 'https://') exec('unlink'); else exec('createLink', url.trim());
        return;
      }
      if (cmd === 'quote') { exec('formatBlock', document.queryCommandValue('formatBlock') === 'blockquote' ? '<p>' : '<blockquote>'); return; }
      if (cmd === 'hr') { exec('insertHorizontalRule'); return; }
      if (cmd === 'image') {
        saveSel();
        openPicker(path => {
          const alt = prompt('Mô tả ảnh (alt):', '') || '';
          ed.focus(); restoreSel();
          const esc = s => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
          document.execCommand('insertHTML', false, `<img src="/${esc(path)}" alt="${esc(alt)}">`);
          sync();
        });
        return;
      }
      exec(cmd);
    });
    btns[cmd] = b;
    bar.append(b);
  });
  const refresh = () => {
    if (sourceMode) return;
    ['bold', 'italic', 'underline', 'insertUnorderedList', 'insertOrderedList'].forEach(c => btns[c]?.setAttribute('aria-pressed', String(document.queryCommandState(c))));
    const blk = (document.queryCommandValue('formatBlock') || 'p').toLowerCase();
    select.value = ['h2', 'h3', 'h4'].includes(blk) ? blk : 'p';
    btns.quote?.setAttribute('aria-pressed', String(blk === 'blockquote'));
  };
  ed.addEventListener('input', sync);
  ed.addEventListener('keyup', refresh);
  ed.addEventListener('mouseup', refresh);
  document.addEventListener('selectionchange', () => { if (document.activeElement === ed) refresh(); });
  // Paste as clean text paragraphs unless it's simple HTML; the server cleans anything left.
  ed.addEventListener('paste', e => {
    const html = e.clipboardData.getData('text/html');
    if (html && !/class="?Mso|<o:p|urn:schemas-microsoft/i.test(html)) return;
    e.preventDefault();
    const text = e.clipboardData.getData('text/plain');
    const esc = s => s.replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]);
    document.execCommand('insertHTML', false, text.split(/\n{2,}/).map(p => '<p>' + esc(p).replace(/\n/g, '<br>') + '</p>').join(''));
  });
  document.execCommand('defaultParagraphSeparator', false, 'p');
  ta.classList.add('rte-source');
  ta.removeAttribute('data-autosize');
  ta.addEventListener('input', () => { if (sourceMode) grow(ta); });
  ta.before(wrap);
  wrap.append(bar, ed, ta);
});
