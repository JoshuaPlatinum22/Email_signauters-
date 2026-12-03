#!/usr/bin/env python3
"""Build the UNE Life Job Board WordPress plugin zip.

Run from the repo root:  python3 tools/build_job_board.py
Output: dist/unelife-job-board.zip  (upload via Plugins > Add New > Upload Plugin)
"""
import sys
import zipfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from build_wp_plugin import scope_css  # noqa: E402

ROOT = Path(__file__).resolve().parent.parent
SLUG = "unelife-job-board"
SRC = ROOT / "wordpress-plugins" / SLUG


def main():
    css = scope_css((SRC / "src" / "board.css").read_text(), ".ulj")
    (SRC / "assets" / "board.css").write_text(css)

    out = ROOT / "dist" / f"{SLUG}.zip"
    out.parent.mkdir(exist_ok=True)
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
        for f in sorted(SRC.rglob("*")):
            if f.is_file() and "src" not in f.relative_to(SRC).parts:
                z.write(f, Path(SLUG) / f.relative_to(SRC))
    print("Built", out)


if __name__ == "__main__":
    main()
