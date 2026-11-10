"""Audit the Lucide compatibility mapping across the application UI.

Run from source/: python scripts/audit-ui-icons.py [--check] [--verbose]
"""

from __future__ import annotations

import argparse
import re
from collections import Counter
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
TARGETS = (
    ROOT / "app",
    ROOT / "resources" / "views",
    ROOT / "resources" / "js",
    ROOT / "resources" / "css",
    ROOT / "public" / "js",
    ROOT / "public" / "html",
)
SUFFIXES = {".php", ".js", ".css", ".html"}
ICON_PATTERN = re.compile(r"\b(?:bi|ph)-[a-z0-9-]+\b")
DYNAMIC_ICON_NAMES = {"bi-toggle-on", "bi-toggle-off", "bi-file-earmark-text-fill"}
FONT_PATTERN = re.compile(r"(?:bootstrap-icons|phosphor-icons)(?:@|/)|font-family:\s*['\"](?:bootstrap-icons|phosphor-icons)", re.I)


def scan() -> tuple[list[tuple[Path, int, Counter[str]]], list[Path]]:
    matches = []
    font_refs = []
    for target in TARGETS:
        if not target.exists():
            continue
        for path in sorted(target.rglob("*")):
            if not path.is_file() or path.suffix not in SUFFIXES:
                continue
            if path.name == "lucide-icons.css":
                continue
            content = path.read_text(encoding="utf-8", errors="replace")
            icons = Counter(ICON_PATTERN.findall(content))
            if icons:
                matches.append((path, sum(icons.values()), icons))
            if FONT_PATTERN.search(content):
                font_refs.append(path)
    return matches, font_refs


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true", help="Exit 1 if an icon is unmapped or a legacy icon font remains")
    parser.add_argument("--verbose", action="store_true", help="List each file containing icon references")
    args = parser.parse_args()

    matches, font_refs = scan()
    unique = set(DYNAMIC_ICON_NAMES)
    for path, count, icons in matches:
        unique.update(icons)
        if args.verbose:
            print(f"{path.relative_to(ROOT)}: {count} icon references")
    for path in font_refs:
        print(f"{path.relative_to(ROOT)}: legacy icon stylesheet reference")
    generated_css = (ROOT / "resources/css/lucide-icons.css").read_text(encoding="utf-8")
    mapped = set(re.findall(r"\.((?:bi|ph)-[a-z0-9-]+)::before", generated_css))
    missing = sorted(name for name in unique if name not in mapped or not (ROOT / f"public/assets/icons/lucide/{name}.svg").is_file())
    for name in missing:
        print(f"UNMAPPED: {name}")
    print(f"TOTAL: {sum(count for _, count, _ in matches)} references, {len(unique)} names, {len(matches)} files (including model-defined and dynamic icons); {len(missing)} unmapped")
    if args.check and (missing or font_refs):
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
