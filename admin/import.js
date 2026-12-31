// Drop a design folder: every file is uploaded to the page slug, keeping its relative path.
(() => {
  const csrf = document.querySelector('meta[name=csrf]')?.content || '';
  const slugEl = document.getElementById('impSlug'), log = document.getElementById('impLog'), drop = document.getElementById('impDrop');
  const OK = /\.(css|js|svg|png|jpe?g|gif|webp|avif|ico|woff2?|ttf|otf|mp4|webm)$/i;
  const line = (text, cls = '') => { const li = document.createElement('li'); li.textContent = text; li.style.color = cls === 'err' ? 'var(--err)' : cls === 'ok' ? 'var(--ok)' : 'var(--muted)'; log.append(li); return li; };
  async function send(slug, path, file) {
    const fd = new FormData();
    fd.append('slug', slug); fd.append('path', path); fd.append('file', file); fd.append('_csrf', csrf);
    const r = await fetch('/admin/import/upload', { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': csrf } });
    const j = await r.json().catch(() => ({ error: 'Lỗi máy chủ' }));
    if (!r.ok) throw new Error(j.error || 'Tải lên thất bại');
  }
  async function run(items) { // items: [{file, path}]
    const slug = slugEl.value.trim().toLowerCase();
    if (!/^[a-z0-9]+(-[a-z0-9]+)*$/.test(slug)) { slugEl.focus(); alert('Hãy nhập slug trang trước (chữ thường, số, dấu gạch ngang).'); return; }
    // Drop the folder's own name from the path: files are relative to the folder root.
    const roots = new Set(items.map(i => i.path.split('/')[0]));
    const strip = items.length > 1 && roots.size === 1 && items.every(i => i.path.includes('/'));
    let ok = 0;
    for (const it of items) {
      const path = strip ? it.path.split('/').slice(1).join('/') : it.path;
      if (/\.html?$/i.test(path)) { continue; }
      if (!OK.test(path)) { line(path + ': bỏ qua (loại tệp không nhận)'); continue; }
      const li = line(path + ' …');
      try { await send(slug, path, it.file); li.textContent = path + ' ✓'; li.style.color = 'var(--ok)'; ok++; }
      catch (e) { li.textContent = path + ': ' + e.message; li.style.color = 'var(--err)'; }
    }
    line(`Xong: ${ok} tệp. Tải lại trang để xem danh sách thư mục.`, 'ok');
  }
  const fromInput = el => [...el.files].map(f => ({ file: f, path: f.webkitRelativePath || f.name }));
  document.getElementById('impDir').addEventListener('change', e => run(fromInput(e.target)));
  document.getElementById('impFiles').addEventListener('change', e => run(fromInput(e.target)));
  async function walk(entry, base, out) {
    if (entry.isFile) { const file = await new Promise(r => entry.file(r)); out.push({ file, path: base + entry.name }); }
    else if (entry.isDirectory) {
      const rd = entry.createReader();
      for (;;) {
        const batch = await new Promise(r => rd.readEntries(r));
        if (!batch.length) break;
        for (const c of batch) await walk(c, base + entry.name + '/', out);
      }
    }
  }
  ['dragenter', 'dragover'].forEach(t => drop.addEventListener(t, e => { e.preventDefault(); drop.style.borderColor = 'var(--accent)'; }));
  ['dragleave', 'drop'].forEach(t => drop.addEventListener(t, e => { e.preventDefault(); drop.style.borderColor = ''; }));
  drop.addEventListener('drop', async e => {
    const out = [];
    for (const it of [...e.dataTransfer.items]) { const en = it.webkitGetAsEntry?.(); if (en) await walk(en, '', out); }
    run(out);
  });
})();
