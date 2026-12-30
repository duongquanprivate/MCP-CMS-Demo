"""Generate the English site in en/ from the Vietnamese pages at the root.

Run from the project root:  python3 tools/build_en.py
Edit tools/i18n_en.json to change translations, then re-run.
"""
import html
import json
import re
import sys
import unicodedata
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "en"

# Vietnamese file -> English file (same order as the menu)
PAGES = {
    "index.html": "index.html",
    "ve-chung-toi.html": "about-us.html",
    "dich-vu.html": "services.html",
    "doi-tau.html": "our-fleet.html",
    "doi-ngu.html": "team.html",
    "tin-tuc.html": "news.html",
    "tuyen-dung.html": "recruitment.html",
    "lien-he.html": "contact.html",
}

# Strings whose translation depends on the page.
OVERRIDES = {
    "tuyen-dung.html": {"Xem thêm": "Load more"},
    "doi-ngu.html": {"Xem thêm": "Load more"},
}

# Multi-node phrases (split by <br>) that need a whole-phrase translation.
PHRASES = {
    "Đối tác<br>chiến lược": "Our Partners",
}

ATTR_RE = re.compile(r'\b(alt|aria-label|placeholder|title|content)="([^"]*)"')
TEXT_RE = re.compile(r">([^<>]+)<")
VI_CHARS = re.compile(r"[ăâđêôơưàáảãạằắẳẵặầấẩẫậèéẻẽẹềếểễệìíỉĩịòóỏõọồốổỗộờớởỡợùúủũụừứửữựỳýỷỹỵ]", re.I)


def nfc(s):
    return unicodedata.normalize("NFC", s)


def build(vi_name, en_name, base, missing):
    src = nfc((ROOT / vi_name).read_text(encoding="utf-8"))
    table = {**base, **OVERRIDES.get(vi_name, {})}

    for vi, en in PHRASES.items():
        src = src.replace(vi, en)

    def tr(raw, quote):
        key = " ".join(html.unescape(raw).split())
        if key in table:
            return html.escape(table[key], quote=quote)
        if VI_CHARS.search(key):
            missing.add((vi_name, key))
        return None

    def text_sub(m):
        raw = m.group(1)
        if not raw.strip():
            return m.group(0)
        out = tr(raw, quote=False)
        if out is None:
            return m.group(0)
        lead = raw[: len(raw) - len(raw.lstrip())]
        trail = raw[len(raw.rstrip()):]
        return f">{lead}{out}{trail}<"

    def attr_sub(m):
        out = tr(m.group(2), quote=True)
        return m.group(0) if out is None else f'{m.group(1)}="{out}"'

    # Translate text outside <script>/<style>.
    parts = re.split(r"(<script\b.*?</script>|<style\b.*?</style>)", src, flags=re.S)
    for i in range(0, len(parts), 2):
        parts[i] = ATTR_RE.sub(attr_sub, TEXT_RE.sub(text_sub, parts[i]))
    s = "".join(parts)

    # Language + paths
    s = s.replace('<html lang="vi">', '<html lang="en">')
    s = re.sub(r'(src|href)="(assets/|styles\.css|main\.js)', r'\1="../\2', s)
    s = s.replace("url(assets/", "url(../assets/")
    s = s.replace("hl=vi", "hl=en")
    for vi, en in PAGES.items():
        s = s.replace(f'href="{vi}"', f'href="{en}"').replace(f'href="{vi}#', f'href="{en}#')

    # Language switcher: point back to the Vietnamese page.
    s = re.sub(r'<a class="lang" href="[^"]*">(.*?)English</a>',
               lambda m: f'<a class="lang" href="../{vi_name}" hreflang="vi" lang="vi">{m.group(1)}Tiếng Việt</a>',
               s, flags=re.S)
    s = add_alternates(s, vi_href=f"../{vi_name}", en_href=en_name)

    (OUT / en_name).write_text(s, encoding="utf-8")


def add_alternates(s, vi_href, en_href):
    s = re.sub(r'\s*<link rel="alternate" hreflang="[^"]*" href="[^"]*">', "", s)
    tags = (f'\n  <link rel="alternate" hreflang="vi" href="{vi_href}">'
            f'\n  <link rel="alternate" hreflang="en" href="{en_href}">')
    return s.replace("</title>", "</title>" + tags, 1)


def link_vi_pages():
    """Point the 'English' button on each Vietnamese page at its English twin."""
    for vi, en in PAGES.items():
        p = ROOT / vi
        s = p.read_text(encoding="utf-8")
        s = re.sub(r'<a class="lang" href="[^"]*"( hreflang="en" lang="en")?>',
                   f'<a class="lang" href="en/{en}" hreflang="en" lang="en">', s)
        s = add_alternates(s, vi_href=vi, en_href=f"en/{en}")
        p.write_text(s, encoding="utf-8")


def main():
    base = {nfc(k): v for k, v in json.loads((Path(__file__).parent / "i18n_en.json").read_text(encoding="utf-8")).items()}
    OUT.mkdir(exist_ok=True)
    missing = set()
    for vi, en in PAGES.items():
        build(vi, en, base, missing)
    link_vi_pages()
    for page, text in sorted(missing):
        print(f"UNTRANSLATED {page}: {text}")
    print(f"Built {len(PAGES)} pages in {OUT.relative_to(ROOT)}/, {len(missing)} untranslated strings.")
    return 1 if missing else 0


if __name__ == "__main__":
    sys.exit(main())
