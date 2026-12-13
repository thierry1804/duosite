"""Génère public/css/site.css depuis ui.css + premium.css, limité aux zones .v3. Usage : python export-css.py"""
import re
from pathlib import Path

ROOT = Path(__file__).parent
OUT = ROOT.parents[2] / "public" / "css" / "site.css"
EXTRA = ROOT / "site-extra.css"


def split_blocks(css):
    """Découpe une feuille en (prélude, corps) de premier niveau."""
    depth, start, head = 0, 0, ""
    for i, ch in enumerate(css):
        if ch == "{":
            if depth == 0:
                head, start = css[start:i].strip(), i + 1
            depth += 1
        elif ch == "}":
            depth -= 1
            if depth == 0:
                yield head, css[start:i]
                start = i + 1


def split_selectors(head):
    depth, cur = 0, ""
    for ch in head:
        depth += (ch == "(") - (ch == ")")
        if ch == "," and depth == 0:
            yield cur.strip()
            cur = ""
        else:
            cur += ch
    yield cur.strip()


def scope(sel):
    if sel == ":root":
        return ".v3"
    if sel == "html":
        return "html"
    if sel == "*":
        return ".v3 *"
    if sel.startswith("*::"):
        return ".v3 " + sel
    if sel == "body":
        return ".v3"
    m = re.match(r"^body((?:\[[^\]]*\]|\.[\w-]+|:[\w-]+\([^)]*\))*)(\s+.*)?$", sel)
    if m:
        return f"body{m[1]} .v3{m[2] or ''}"
    return ".v3 " + sel


def convert(css):
    out = []
    for head, body in split_blocks(css):
        if head.startswith(("@keyframes", "@font-face")):
            out.append(f"{head}{{{body}}}")
        elif head.startswith("@"):
            out.append(f"{head}{{\n{convert(body)}\n}}")
        else:
            out.append(",".join(scope(s) for s in split_selectors(head)) + f"{{{body}}}")
    return "\n".join(out)


source = "\n".join((ROOT / f).read_text(encoding="utf-8") for f in ("ui.css", "premium.css"))
source = re.sub(r"/\*.*?\*/", "", source, flags=re.S)
result = "/* Généré par docs/front-redesign/v3-couleurs/export-css.py : ne pas modifier à la main. */\n" + convert(source)
if EXTRA.exists():
    result += "\n" + EXTRA.read_text(encoding="utf-8")
OUT.write_text(result + "\n", encoding="utf-8", newline="\n")
print(OUT, len(result))
