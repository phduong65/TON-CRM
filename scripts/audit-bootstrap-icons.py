"""Check that application icon classes resolve to Bootstrap Icons.

Run from source/: python scripts/audit-bootstrap-icons.py --check
"""

from __future__ import annotations

import argparse
import re
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
TARGETS = (
    ROOT / "app",
    ROOT / "resources" / "views",
    ROOT / "resources" / "js",
    ROOT / "resources" / "css",
    ROOT / "public" / "html",
)
SUFFIXES = {".php", ".js", ".css", ".html"}
BOOTSTRAP_CLASS = re.compile(r"(?<![\w-])bi-([a-z0-9-]+)")
OTHER_ICON_CLASS = re.compile(r"(?<![\w-])(?:ph-|fa-|mdi-|material-icons)\b")
DYNAMIC_NAMES = {"check-circle", "x-circle", "exclamation-circle", "info-circle"}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true", help="Return a nonzero status on errors")
    args = parser.parse_args()

    stylesheet = ROOT / "node_modules/bootstrap-icons/font/bootstrap-icons.css"
    if not stylesheet.is_file():
        print("Bootstrap Icons package is missing; run npm install.")
        return 1

    available = set(re.findall(r"\.bi-([a-z0-9-]+)::before", stylesheet.read_text(encoding="utf-8")))
    used = set(DYNAMIC_NAMES)
    errors = []

    for target in TARGETS:
        if not target.exists():
            continue
        for path in target.rglob("*"):
            if not path.is_file() or path.suffix not in SUFFIXES or path.name == "lucide-icons.css":
                continue
            content = path.read_text(encoding="utf-8", errors="replace")
            used.update(BOOTSTRAP_CLASS.findall(content))
            if OTHER_ICON_CLASS.search(content):
                errors.append(f"{path.relative_to(ROOT)}: non-Bootstrap icon class")
            if "assets/icons/lucide/" in content or "lucide-icons.css" in content:
                errors.append(f"{path.relative_to(ROOT)}: Lucide icon asset reference")

    missing = sorted(used - available)
    errors.extend(f"Unknown Bootstrap icon: bi-{name}" for name in missing)

    app_css = (ROOT / "resources/css/app.css").read_text(encoding="utf-8")
    if "@import 'bootstrap-icons/font/bootstrap-icons.css';" not in app_css:
        errors.append("resources/css/app.css: Bootstrap Icons font is not imported")

    for error in errors:
        print(error)
    print(f"Checked {len(used)} Bootstrap icon names; {len(errors)} errors")
    return 1 if args.check and errors else 0


if __name__ == "__main__":
    raise SystemExit(main())
