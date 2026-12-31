// Runs inside the builder iframe: makes the rendered page editable in place and reports edits to the shell.
(() => {
  const cfg = JSON.parse(document.getElementById('cms-builder-config').textContent);
  const targets = new Map(); // element -> target
  const byId = new Map();    // edit id -> [elements]
  const send = msg => parent.postMessage({ src: 'cms-frame', ...msg }, location.origin);
  const urlOf = p => (/^https?:\/\//.test(p) ? p : '/' + p.replace(/^\/+/, ''));
  const h = (tag, props = {}, ...kids) => { const n = Object.assign(document.createElement(tag), props); n.append(...kids); return n; };

  // ---- Find editable things -------------------------------------------------------------------------
  function register(el, t) {
    t.el = el;
    targets.set(el, t);
    el.dataset.ce = t.kind === 'bg' ? 'bg' : t.kind === 'image' ? 'image' : 'text';
    if (t.global) el.dataset.global = '';
    if (!byId.has(t.id)) byId.set(t.id, []);
    byId.get(t.id).push(el);
  }
  document.querySelectorAll('[data-cms]').forEach(el => {
    const key = el.dataset.cms, m = /^(g?)(t|a|img|bg)\d+$/.exec(key);
    if (!m) return;
    const kind = { t: 'text', a: 'text', img: 'image', bg: 'bg' }[m[2]];
    register(el, { kind, key, global: !!m[1], link: m[2] === 'a', id: 'f:' + key });
  });
  document.querySelectorAll('[data-cms-item] [data-f]').forEach(el => {
    const root = el.closest('[data-cms-item]');
    const [c, id] = root.dataset.cmsItem.split(':');
    const def = cfg.collections[c]?.fields[el.dataset.f];
    if (!def || !['text', 'textarea', 'image'].includes(def.type)) return;
    register(el, { kind: def.type === 'image' ? 'image' : 'text', item: { c, id: +id }, field: el.dataset.f, multiline: def.type === 'textarea',
      id: `i:${c}:${id}:${el.dataset.f}`, label: cfg.collections[c].label });
  });

  // ---- Reporting edits ------------------------------------------------------------------------------
  function report(t, value, extra = '') {
    if (t.item) {
      send({ type: 'change', id: t.id, edit: { kind: 'item', c: t.item.c, id: t.item.id, field: t.field, value } });
    } else {
      const key = t.key + extra;
      send({ type: 'change', id: 'f:' + key, edit: { kind: 'field', key, value } });
    }
  }
  const siblings = t => (t.item ? [t.el] : byId.get(t.id));

  // ---- Text -----------------------------------------------------------------------------------------
  function read(el) {
    let s = '';
    const walk = n => {
      for (const c of n.childNodes) {
        if (c.nodeType === 3) s += c.data;
        else if (c.nodeName === 'BR') s += '\n';
        else if (c.nodeType === 1) { if (/^(DIV|P)$/.test(c.nodeName) && s && !s.endsWith('\n')) s += '\n'; walk(c); }
      }
    };
    walk(el);
    return s.replace(/\u00a0/g, ' ').split('\n').map(l => l.replace(/[ \t]+/g, ' ').trim()).join('\n').trim();
  }
  function write(el, value) {
    el.textContent = '';
    value.split('\n').forEach((line, i) => { if (i) el.append(document.createElement('br')); el.append(line); });
  }
  function makeEditable(t) {
    const el = t.el;
    el.contentEditable = 'plaintext-only';
    if (el.contentEditable !== 'plaintext-only') el.contentEditable = 'true';
    el.spellcheck = false;
    el.addEventListener('focus', () => select(t));
    el.addEventListener('input', () => {
      el.dataset.dirty = '1';
      const v = read(el);
      report(t, v);
      if (!t.item) byId.get(t.id).forEach(o => { if (o !== el) write(o, v); });
    });
    el.addEventListener('blur', () => { if (el.dataset.dirty) { write(el, read(el)); delete el.dataset.dirty; } });
    el.addEventListener('keydown', e => {
      e.stopPropagation(); // keep the site's own key handlers (accordions, menus) out of the way
      if (e.key === 'Escape') { el.blur(); return; }
      if ((e.metaKey || e.ctrlKey) && /^[biu]$/i.test(e.key)) e.preventDefault();
      if (e.key === 'Enter' && !e.isComposing) {
        e.preventDefault();
        if (!t.item || t.multiline) {
          const sel = getSelection(), r = sel.getRangeAt(0);
          r.deleteContents();
          const br = document.createElement('br');
          r.insertNode(br);
          if (!br.nextSibling) br.after(document.createElement('br'));
          r.setStartAfter(br); r.collapse(true);
          sel.removeAllRanges(); sel.addRange(r);
          el.dispatchEvent(new Event('input'));
        } else el.blur();
      }
    });
    el.addEventListener('keyup', e => e.stopPropagation());
    el.addEventListener('paste', e => {
      e.preventDefault();
      let s = e.clipboardData.getData('text/plain').replace(/\r/g, '');
      if (t.item && !t.multiline) s = s.replace(/\n+/g, ' ');
      document.execCommand('insertText', false, s);
    });
    el.addEventListener('drop', e => e.preventDefault());
  }
  targets.forEach(t => { if (t.kind === 'text') makeEditable(t); });

  // ---- Images ---------------------------------------------------------------------------------------
  function applyImage(t, path) {
    siblings(t).forEach(el => {
      if (t.kind === 'bg') {
        // Built-in pages use the --bg-img variable; pages added through the CMS use a plain inline background.
        if (/background(-image)?\s*:[^;]*url\(/i.test(el.getAttribute('style') || '')) el.style.backgroundImage = `url("${urlOf(path)}")`;
        else el.style.setProperty('--bg-img', `url("${urlOf(path)}")`);
      }
      else { el.removeAttribute('srcset'); el.src = urlOf(path); }
    });
  }

  // ---- Floating toolbar ----------------------------------------------------------------------------
  const bar = h('div', { id: 'cmsb-bar', hidden: true });
  document.body.append(bar);
  let current = null;
  function select(t) {
    if (current && current !== t) current.el.classList.remove('cmsb-sel');
    current = t;
    t.el.classList.add('cmsb-sel');
    bar.textContent = '';
    if (t.link) {
      const href = h('input', { value: t.el.getAttribute('href') || '', placeholder: 'Đường dẫn (https://… hoặc trang.html)', spellcheck: false, ariaLabel: 'Đường dẫn' });
      href.addEventListener('input', () => { siblings(t).forEach(o => o.setAttribute('href', href.value)); report(t, href.value, '@href'); });
      bar.append(href);
    }
    if (t.kind === 'image' || t.kind === 'bg') {
      bar.append(h('button', { className: 'pri', type: 'button', onclick: () => send({ type: 'pick-image', id: t.id }) }, t.kind === 'bg' ? 'Đổi ảnh nền' : 'Đổi ảnh'));
      if (t.kind === 'image' && !t.item) {
        const alt = h('input', { value: t.el.alt || '', placeholder: 'Mô tả ảnh (alt)', ariaLabel: 'Mô tả ảnh' });
        alt.addEventListener('input', () => { siblings(t).forEach(o => { o.alt = alt.value; }); report(t, alt.value, '@alt'); });
        bar.append(alt);
      }
    }
    if (t.item) {
      bar.append(h('a', { href: `/admin/c/${t.item.c}/${t.item.id}`, target: '_blank', rel: 'noopener' }, 'Mở mục ↗'));
    }
    if (t.global) bar.append(h('span', { className: 'tag' }, 'Dùng chung mọi trang'));
    if (!bar.childNodes.length) { bar.hidden = true; return; }
    bar.hidden = false;
    place();
  }
  function deselect() {
    current?.el.classList.remove('cmsb-sel');
    current = null;
    bar.hidden = true;
  }
  function place() {
    if (!current || bar.hidden) return;
    const r = current.el.getBoundingClientRect(), b = bar.getBoundingClientRect();
    let top, left = Math.min(Math.max(r.left, 8), innerWidth - b.width - 8);
    if (current.kind === 'bg') top = Math.max(r.top, 0) + 10;
    else top = r.top - b.height - 8 < 8 ? r.bottom + 8 : r.top - b.height - 8;
    bar.style.top = Math.min(Math.max(top, 8), innerHeight - b.height - 8) + 'px';
    bar.style.left = left + 'px';
  }
  addEventListener('scroll', place, { passive: true });
  addEventListener('resize', place);

  // ---- Pointer handling ------------------------------------------------------------------------------
  const nearest = el => { for (let n = el; n && n !== document.documentElement; n = n.parentElement) if (targets.has(n)) return targets.get(n); return null; };
  function targetAt(e) {
    let t = nearest(e.target);
    if (!t || t.kind === 'bg') {
      // An image can sit under an overlay: look through everything at this point.
      const img = document.elementsFromPoint(e.clientX, e.clientY).find(n => targets.get(n)?.kind === 'image');
      if (img) t = targets.get(img);
    }
    return t;
  }
  let hover = null;
  document.addEventListener('mouseover', e => {
    if (bar.contains(e.target)) return;
    const t = targetAt(e);
    if (hover === t) return;
    hover?.el.classList.remove('cmsb-hover');
    hover = t;
    t?.el.classList.add('cmsb-hover');
  });
  document.addEventListener('mouseleave', () => { hover?.el.classList.remove('cmsb-hover'); hover = null; });
  document.addEventListener('click', e => {
    if (bar.contains(e.target)) return;
    if (e.target.closest('a')) e.preventDefault();
    const t = targetAt(e);
    if (t && t.kind !== 'text') { e.preventDefault(); select(t); }
    else if (!t) deselect();
  }, true);
  document.addEventListener('submit', e => e.preventDefault(), true);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') deselect();
    if ((e.metaKey || e.ctrlKey) && e.key === 's') { e.preventDefault(); send({ type: 'save' }); }
  });

  // ---- Messages from the shell ---------------------------------------------------------------------
  addEventListener('message', e => {
    if (e.origin !== location.origin || e.source !== parent || e.data?.src !== 'cms-builder') return;
    if (e.data.type === 'image-picked') {
      const t = targets.get(byId.get(e.data.id)?.[0]);
      if (!t || !e.data.path) return;
      applyImage(t, e.data.path);
      report(t, e.data.path);
      requestAnimationFrame(place);
    }
  });
  document.documentElement.classList.add('cmsb');
})();
