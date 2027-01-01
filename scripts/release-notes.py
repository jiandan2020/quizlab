#!/usr/bin/env python3
"""Generate four-section Release notes from the CHANGELOG entry for a version.

Usage: python3 scripts/release-notes.py X.Y.Z [CHANGELOG.md]

The CHANGELOG entry is the single source of truth. If the entry already
contains 新增/修复/改动 subsections they are reused as written; otherwise
each sentence is classified by keyword (修复类 -> 修复, 新增类 -> 新增,
其余 -> 改动) so a fix is never buried under 改动.
"""
import re
import sys

FIX_WORDS = ("修复", "修好", "修正", "不再", "错误", "失效", "漏出", "泄漏", "泄露")
NEW_WORDS = ("新增", "增加", "加入", "支持", "上线")


def extract_entry(changelog: str, version: str) -> str:
    pattern = re.compile(
        r"^##\s+v" + re.escape(version) + r"\s*$\n(.*?)(?=^##\s+v|\Z)",
        re.MULTILINE | re.DOTALL,
    )
    match = pattern.search(changelog)
    if not match or not match.group(1).strip():
        sys.exit(f"CHANGELOG.md has no entry for v{version}; refusing to release without notes")
    return match.group(1).strip()


def split_sentences(text: str) -> list:
    text = re.sub(r"\s+", " ", text).strip()
    parts = re.split(r"(?<=[。；])", text)
    return [p.strip() for p in parts if p.strip()]


def classify(entry: str) -> dict:
    sections = {"新增": [], "修复": [], "改动": []}
    if re.search(r"^###\s+(新增|修复|改动)", entry, re.MULTILINE):
        current = "改动"
        for line in entry.splitlines():
            heading = re.match(r"^###\s+(新增|修复|改动)\s*$", line.strip())
            if heading:
                current = heading.group(1)
            elif line.strip() and line.strip() != "无":
                sections[current].append(line.strip().lstrip("- ").strip())
        return sections
    for sentence in split_sentences(entry):
        if any(word in sentence for word in FIX_WORDS):
            sections["修复"].append(sentence)
        elif any(word in sentence for word in NEW_WORDS):
            sections["新增"].append(sentence)
        else:
            sections["改动"].append(sentence)
    return sections


def render(version: str, entry: str) -> str:
    sections = classify(entry)
    first = split_sentences(entry)
    summary = first[0] if first else f"v{version}"
    lines = [f"## v{version}", "", summary, ""]
    for name in ("新增", "修复", "改动"):
        lines.append(f"### {name}")
        items = sections[name]
        if items:
            lines.extend(f"- {item}" for item in items)
        else:
            lines.append("- 无")
        lines.append("")
    lines += [
        "### 包文件",
        f"- 附件 `quizlab-v{version}.zip`：顶层 `quizlab/`，仅含 `app/`、`public/`、"
        "`VERSION`、`README.md`；站内更新上传此包即可，不要套双层目录、不要动 `data/`。",
        "",
        "本项目由 AI 辅助创作。",
    ]
    return "\n".join(lines) + "\n"


def main() -> None:
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    version = sys.argv[1].lstrip("v")
    path = sys.argv[2] if len(sys.argv) > 2 else "CHANGELOG.md"
    with open(path, encoding="utf-8") as fh:
        changelog = fh.read()
    sys.stdout.write(render(version, extract_entry(changelog, version)))


if __name__ == "__main__":
    main()
