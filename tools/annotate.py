"""Mark the editable parts of the Vietnamese pages for the CMS.

Adds attributes to the HTML without changing anything else:
  data-cms="t3"            editable text (t), link (a), image (img) or background (bg)
  data-cms-list="news"     container whose children are items of a collection
  data-f="name"            field inside a collection item

Header and footer keys start with "g" (shared by all pages).
Run once from the project root, then rebuild English:  python3 tools/annotate.py && python3 tools/build_en.py
Safe to re-run: pages that already carry data-cms attributes are skipped.
"""
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PAGES = ["index.html", "ve-chung-toi.html", "dich-vu.html", "doi-tau.html",
         "doi-ngu.html", "tin-tuc.html", "tuyen-dung.html", "lien-he.html"]

VOID = {"area", "base", "br", "col", "embed", "hr", "img", "input", "link", "meta", "source", "track", "wbr"}
SKIP_TAGS = {"script", "style", "title", "svg", "iframe", "textarea", "select", "option", "head"}

# Collections: (page, container match, collection, extra container attrs, field rules)
# A rule is (tag, class or None, field). "dd*" style rules are not needed: specs use the <dl>.
LISTS = [
    ("tin-tuc.html", 'id="posts"', "news", "", [("b", None, "source"), ("img", None, "image"), ("p", None, "body")]),
    ("tuyen-dung.html", 'id="jobList"', "jobs", "", [("h3", None, "title"), ("p", None, "meta")]),
    ("doi-ngu.html", 'id="members"', "team", "", [("img", None, "photo"), ("h3", None, "name"), ("p", None, "role")]),
    ("doi-tau.html", 'data-panel="cont"', "ships", ' data-cms-filter="kind=cont" data-cms-open-first',
     [("span", "no", "#index"), ("span", "nm", "name"), ("dl", None, "specs"), ("img", None, "photo")]),
    ("doi-tau.html", 'data-panel="tank"', "ships", ' data-cms-filter="kind=tank" data-cms-open-first',
     [("span", "no", "#index"), ("span", "nm", "name"), ("dl", None, "specs"), ("img", None, "photo")]),
    ("index.html", 'class="logo-grid"', "partners", "", [("img", None, "logo")]),
    ("ve-chung-toi.html", 'class="logo-grid"', "partners", "", [("img", None, "logo")]),
    ("ve-chung-toi.html", 'id="tlTrack"', "timeline", "", [("h3", None, "year"), ("p", None, "text")]),
]

TOKEN = re.compile(r"<!--.*?-->|<(script|style)\b.*?</\1\s*>|</?[a-zA-Z][^>]*>|[^<]+", re.S)


class Node:
    def __init__(self, tag, start, open_end, attrs, parent):
        self.tag, self.start, self.open_end, self.attrs, self.parent = tag, start, open_end, attrs, parent
        self.children = []  # Node or ("text", start, end)
        self.end = None

    def has_class(self, c):
        m = re.search(r'\bclass="([^"]*)"', self.attrs)
        return bool(m and c in m.group(1).split())

    def inside(self, tag):
        n = self.parent
        while n:
            if n.tag == tag:
                return True
            n = n.parent
        return False


def parse(src):
    root = Node("#root", 0, 0, "", None)
    cur = root
    for m in TOKEN.finditer(src):
        t = m.group(0)
        if t.startswith("<!--"):
            continue
        if m.group(1):  # script/style block
            n = Node(m.group(1).lower(), m.start(), m.end(), "", cur)
            n.end = m.end()
            cur.children.append(n)
            continue
        if t.startswith("</"):
            tag = t[2:-1].strip().lower()
            n = cur
            while n is not root and n.tag != tag:
                n = n.parent
            if n is not root:
                n.end = m.end()
                cur = n.parent
            continue
        if t.startswith("<"):
            tm = re.match(r"<([a-zA-Z][\w-]*)(.*?)/?>$", t, re.S)
            tag = tm.group(1).lower()
            n = Node(tag, m.start(), m.end(), tm.group(2), cur)
            cur.children.append(n)
            if tag in VOID or t.endswith("/>") or tag == "!doctype":
                n.end = m.end()
            else:
                cur = n
            continue
        cur.children.append(("text", m.start(), m.end()))
    return root


def walk(n):
    yield n
    for c in n.children:
        if isinstance(c, Node):
            yield from walk(c)


def text_of(src, n):
    return "".join(src[c[1]:c[2]] for c in n.children if isinstance(c, tuple)).strip()


def annotate(name):
    src = (ROOT / name).read_text(encoding="utf-8")
    if "data-cms=" in src or "data-cms-list=" in src:
        print(f"skip {name} (already annotated)")
        return
    tree = parse(src)
    inserts = []  # (offset, text)

    def add_attr(n, attr):
        inserts.append((n.start + 1 + len(n.tag), attr))

    # 1. collections
    list_nodes = set()
    for page, match, coll, extra, rules in LISTS:
        if page != name:
            continue
        cont = next(n for n in walk(tree) if match in n.attrs)
        list_nodes.add(id(cont))
        add_attr(cont, f' data-cms-list="{coll}"{extra}')
        for item in (c for c in cont.children if isinstance(c, Node)):
            for n in walk(item):
                for tag, cls, field in rules:
                    if n.tag == tag and (cls is None or n.has_class(cls)) and not n.inside("dl"):
                        if tag == "p" and n.parent.tag == "div" and n.parent.has_class("post-top"):
                            continue
                        add_attr(n, f' data-f="{field}"')

    def in_list(n):
        p = n
        while p:
            if id(p) in list_nodes:
                return True
            p = p.parent
        return False

    # 2. page + global fields, in document order
    counters = {"page": 0, "global": 0}

    def key(n, prefix):
        region = "global" if (n.inside("header") or n.inside("footer") or n.tag in ("header", "footer")) else "page"
        counters[region] += 1
        return ("g" if region == "global" else "") + f"{prefix}{counters[region]}"

    body = next(n for n in walk(tree) if n.tag == "body")
    for n in walk(body):
        if n.tag in SKIP_TAGS or any(n.inside(t) for t in SKIP_TAGS) or in_list(n):
            continue
        if n.has_class("lang") or n.inside("form") and n.tag == "button" and False:
            continue
        if n.tag == "img":
            add_attr(n, f' data-cms="{key(n, "img")}"')
            continue
        if "--bg-img:url(" in n.attrs:
            add_attr(n, f' data-cms="{key(n, "bg")}"')
        if n.has_class("lang") or (n.parent and n.parent.has_class("lang")):
            continue
        kids = [c for c in n.children if isinstance(c, Node)]
        texts = [c for c in n.children if isinstance(c, tuple) and src[c[1]:c[2]].strip()]
        if not texts:
            continue
        if all(k.tag == "br" for k in kids):
            add_attr(n, f' data-cms="{key(n, "a" if n.tag == "a" else "t")}"')
        elif all(k.tag in ("svg", "br") for k in kids) and len(texts) == 1 and not any(k.tag == "br" for k in kids):
            # text next to an icon: wrap the text so it can be replaced on its own
            t = texts[0]
            raw = src[t[1]:t[2]]
            lead = len(raw) - len(raw.lstrip())
            trail = len(raw) - len(raw.rstrip())
            k = key(n, "t")
            inserts.append((t[1] + lead, f'<span data-cms="{k}">'))
            inserts.append((t[2] - trail, "</span>"))
        else:
            print(f"  ! {name}: mixed content in <{n.tag}{n.attrs[:40]}> not editable: {text_of(src, n)[:50]!r}")

    for off, text in sorted(inserts, key=lambda x: x[0], reverse=True):
        src = src[:off] + text + src[off:]
    (ROOT / name).write_text(src, encoding="utf-8")
    print(f"{name}: {counters['page']} page fields, {counters['global']} global fields")


def main():
    for p in PAGES:
        annotate(p)
    return 0


if __name__ == "__main__":
    sys.exit(main())
