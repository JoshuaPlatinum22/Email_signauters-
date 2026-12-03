#!/usr/bin/env python3
"""Build the WordPress plugin from the static site.

Run from the repo root:  python3 tools/build_wp_plugin.py
Output: dist/unelife-signature-builder.zip  (upload via Plugins > Add New > Upload Plugin)
"""
import re
import shutil
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SLUG = "unelife-signature-builder"
OUT = ROOT / "dist" / SLUG
SCOPE = ".ulsb"


def scope_selector(sel: str, scope: str = SCOPE) -> str:
    sel = sel.strip()
    if sel in (":root", "body"):
        return scope
    if sel == "*":
        return f"{scope}, {scope} *"
    if sel.startswith("&"):  # "&.foo" targets the scope element itself
        return scope + sel[1:]
    return f"{scope} {sel}"


def scope_css(css: str, scope: str = SCOPE) -> str:
    """Prefix every selector with the scope class so the theme and the plugin don't clash."""
    out, i = [], 0
    css = re.sub(r"/\*.*?\*/", "", css, flags=re.S)
    while i < len(css):
        brace = css.find("{", i)
        if brace == -1:
            out.append(css[i:])
            break
        head = css[i:brace].strip()
        if head.startswith("@media"):
            # find matching close brace of the @media block
            depth, j = 1, brace + 1
            while depth:
                if css[j] == "{":
                    depth += 1
                elif css[j] == "}":
                    depth -= 1
                j += 1
            out.append(f"{head} {{\n{scope_css(css[brace + 1:j - 1], scope)}}}\n")
            i = j
            continue
        end = css.find("}", brace)
        body = css[brace + 1:end].strip()
        # !important on every declaration so even aggressive theme rules can't override the builder.
        decls = [d.strip() for d in body.split(";") if d.strip()]
        body = "; ".join(d if d.endswith("!important") else d + " !important" for d in decls) + ";"
        sels = ", ".join(scope_selector(s, scope) for s in head.split(","))
        out.append(f"{sels} {{ {body} }}\n")
        i = end + 1
    return "".join(out)


def main():
    if OUT.parent.exists():
        shutil.rmtree(OUT.parent)
    (OUT / "assets").mkdir(parents=True)

    html = (ROOT / "index.html").read_text()
    start = html.index('<section class="hero">')
    end = html.index("</main>") + len("</main>")
    markup = html[start:end]
    # Entities only, so the markup survives any page encoding.
    markup = markup.encode("ascii", "xmlcharrefreplace").decode("ascii")

    css = scope_css((ROOT / "styles.css").read_text())
    # Neutralise common theme styles leaking into the builder.
    css = (
        f"{SCOPE} {{ all: initial; display: block; }}\n"
        + css
        + f"{SCOPE} h1, {SCOPE} h2, {SCOPE} p:not([style]), {SCOPE} ol, {SCOPE} li, {SCOPE} label, {SCOPE} button, {SCOPE} input, {SCOPE} textarea, {SCOPE} summary"
        " { font-family: inherit !important; letter-spacing: normal !important; text-transform: none !important; }\n"
        f"{SCOPE} h1, {SCOPE} h2, {SCOPE} h3 {{ color: inherit !important; font-weight: 700 !important; text-align: left !important; }}\n"
        # WordPress themes often style tables/images; keep the signature preview faithful.
        f"{SCOPE} .sig-preview table, {SCOPE} .sig-preview td {{ border: 0 !important; background: transparent !important; width: auto !important; margin: 0 !important; }}\n"
        f"{SCOPE} .sig-preview img {{ box-shadow: none !important; border-radius: 0 !important; }}\n"
        f"{SCOPE} .hero {{ border-radius: 14px !important; }}\n"
        f"{SCOPE} button {{ box-shadow: none; line-height: 1.2 !important; }}\n"
        f"{SCOPE} .tab, {SCOPE} .seg__btn {{ background: transparent !important; }}\n"
        f"{SCOPE} .seg__btn.is-active {{ background: #fff !important; }}\n"
    )
    (OUT / "assets" / "ulsb.css").write_text(css)
    shutil.copy(ROOT / "app.js", OUT / "assets" / "ulsb.js")
    shutil.copy(ROOT / "assets" / "unelife-banner.png", OUT / "assets" / "unelife-banner.png")

    php = (ROOT / "tools" / "plugin-template.php").read_text()
    php = php.replace("/*__MARKUP__*/", markup.replace("'", "\\'"))
    (OUT / f"{SLUG}.php").write_text(php)

    zpath = OUT.parent / f"{SLUG}.zip"
    with zipfile.ZipFile(zpath, "w", zipfile.ZIP_DEFLATED) as z:
        for f in sorted(OUT.rglob("*")):
            z.write(f, f.relative_to(OUT.parent))
    print("Built", zpath)


if __name__ == "__main__":
    main()
