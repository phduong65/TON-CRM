"""Report likely icon-only buttons and links that have no accessible name.

This is a source audit, so dynamic Blade text is treated as a possible name.
Run from source/: python scripts/audit-ui-controls.py
"""

from __future__ import annotations

import re
import sys
from html.parser import HTMLParser
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
VIEW_ROOT = ROOT / "resources" / "views"
ICON = re.compile(r"\b(?:bi|ph)-[a-z0-9-]+\b")
BLADE_COMMENT = re.compile(r"\{\{--.*?--\}\}", re.S)
DIRECTIVE = re.compile(r"@(?:if|elseif|foreach|can)\([^\n]*?\)|@(?:endif|endforeach|endcan|else|endphp|php)\b")


class ControlParser(HTMLParser):
    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.line = 0
        self.controls: list[tuple[int, str, dict[str, str], str]] = []
        self.stack: list[tuple[int, str, dict[str, str], list[str]]] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        attr_map = {key: value or "" for key, value in attrs}
        if self.stack and (ICON.search(attr_map.get("class", "")) or tag == "svg"):
            self.stack[-1][3].append("__ICON__")
        if self.stack and tag == "img":
            self.stack[-1][3].append(attr_map.get("alt") or "__ICON__")
        if tag in {"button", "a"}:
            self.stack.append((self.getpos()[0], tag, attr_map, []))

    def handle_endtag(self, tag: str) -> None:
        if self.stack and self.stack[-1][1] == tag:
            line, kind, attrs, pieces = self.stack.pop()
            self.controls.append((line, kind, attrs, "".join(pieces)))

    def handle_data(self, data: str) -> None:
        if self.stack:
            self.stack[-1][3].append(data)


def main() -> int:
    sys.stdout.reconfigure(encoding="utf-8")
    findings = []
    for path in sorted(VIEW_ROOT.rglob("*.blade.php")):
        source = BLADE_COMMENT.sub("", path.read_text(encoding="utf-8", errors="replace"))
        parser = ControlParser()
        parser.feed(source)
        for line, kind, attrs, content in parser.controls:
            if not ICON.search(attrs.get("class", "")) and "__ICON__" not in content:
                continue
            if any(attrs.get(name) for name in ("aria-label", "aria-labelledby", "title")):
                continue
            content = DIRECTIVE.sub("", content.replace("__ICON__", "")).strip()
            if not content:
                context = " ".join(
                    f"{name}={attrs[name][:70]}"
                    for name in ("class", "onclick", "href", "data-modal-close")
                    if attrs.get(name)
                )
                findings.append(f"{path.relative_to(ROOT)}:{line}: {kind} {context}")
    print("\n".join(findings))
    print(f"TOTAL: {len(findings)} likely unnamed icon-only controls")
    return 1 if findings else 0


if __name__ == "__main__":
    raise SystemExit(main())
