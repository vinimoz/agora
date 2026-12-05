#!/usr/bin/env python3
"""Pass 1 – Read-only audit of Nextcloud app translation source code.

Focus for 1.8.0:
  * Reduce translation keys by converting unnecessary n() calls to t().
  * Detect sentence fragments and concatenations.
  * Enforce the controlled Inquiry vocabulary.

The scanner never modifies source files. It writes reports to the
selected output directory only.
"""

from __future__ import annotations

import argparse
import ast
import fnmatch
import json
import re
import sys
from collections import Counter, defaultdict
from dataclasses import asdict, dataclass
from pathlib import Path
from typing import Iterable

# ---------------------------------------------------------------------------
# Import shared vocabulary (same directory as this script)
# ---------------------------------------------------------------------------
sys.path.insert(0, str(Path(__file__).parent))
from translation_vocabulary import (  # noqa: E402
    APP_ID,
    REQUIRES_TRANSLATORS_HINT,
    VOCABULARY,
    VocabularyViolation,
    check_term,
)

SOURCE_EXTENSIONS = {
    ".php", ".phtml", ".inc",
    ".js", ".mjs", ".cjs", ".jsx", ".ts", ".tsx", ".vue", ".html",
}
DEFAULT_EXCLUDED_DIRS = {
    ".git", ".github", ".idea", ".vscode", "node_modules", "vendor",
    "js", "dist", "build", "coverage", "translationfiles", "l10n",
}


@dataclass
class Message:
    file: str
    line: int
    function: str
    kind: str
    singular: str
    plural: str | None
    context_hint: str | None
    raw_call: str
    start: int = 0          
    end: int = 0          
    # Pass-1 specific fields
    recommended_action: str = "keep"          # keep | convert_to_t | review
    r9_violation: bool = False                # n() without %n
    fragment_risk: bool = False               # adjacent t() calls
    vocabulary_violations: list[dict] | None = None


# ---------------------------------------------------------------------------
# Source utilities (largely unchanged from your original script)
# ---------------------------------------------------------------------------

def read_lines(path: Path) -> list[str]:
    try:
        return path.read_text(encoding="utf-8").splitlines()
    except UnicodeDecodeError:
        return path.read_text(encoding="utf-8", errors="replace").splitlines()


def load_ignore_patterns(root: Path) -> list[str]:
    patterns: list[str] = []
    for filename in (".l10nignore", ".translationtoolignore"):
        path = root / filename
        if not path.is_file():
            continue
        for raw in read_lines(path):
            value = raw.strip()
            if value and not value.startswith("#"):
                patterns.append(value.replace("\\", "/").rstrip("/"))
    return patterns


def is_ignored(rel: str, patterns: list[str]) -> bool:
    rel = rel.replace("\\", "/").lstrip("./")
    parts = rel.split("/")
    if any(part in DEFAULT_EXCLUDED_DIRS for part in parts[:-1]):
        return True
    for pattern in patterns:
        p = pattern.lstrip("./")
        if fnmatch.fnmatch(rel, p) or fnmatch.fnmatch(Path(rel).name, p):
            return True
        if rel == p or rel.startswith(p.rstrip("/") + "/"):
            return True
    return False


def iter_source_files(root: Path, patterns: list[str]) -> Iterable[Path]:
    for path in sorted(root.rglob("*")):
        if not path.is_file() or path.suffix.lower() not in SOURCE_EXTENSIONS:
            continue
        rel = path.relative_to(root).as_posix()
        if not is_ignored(rel, patterns):
            yield path


# ---------------------------------------------------------------------------
# Call parsing (re-used from your original script)
# ---------------------------------------------------------------------------

def skip_quoted(text: str, i: int, quote: str) -> int:
    i += 1
    while i < len(text):
        if text[i] == "\\":
            i += 2
            continue
        if text[i] == quote:
            return i + 1
        i += 1
    return len(text)


def skip_comment(text: str, i: int) -> int | None:
    if text.startswith("//", i) or text[i] == "#":
        j = text.find("\n", i)
        return len(text) if j < 0 else j
    if text.startswith("/*", i):
        j = text.find("*/", i + 2)
        return len(text) if j < 0 else j + 2
    if text.startswith("<!--", i):
        j = text.find("-->", i + 4)
        return len(text) if j < 0 else j + 3
    return None


def split_call_arguments(text: str, open_paren: int) -> tuple[list[str], int]:
    args: list[str] = []
    start = open_paren + 1
    i = start
    paren = bracket = brace = 0
    quote: str | None = None
    while i < len(text):
        ch = text[i]
        if quote:
            if ch == "\\":
                i += 2
                continue
            if ch == quote:
                quote = None
            i += 1
            continue
        if ch in "'\"`":
            quote = ch
            i += 1
            continue
        comment_end = skip_comment(text, i)
        if comment_end is not None:
            i = comment_end
            continue
        if ch == "(":
            paren += 1
        elif ch == ")":
            if paren == 0 and bracket == 0 and brace == 0:
                tail = text[start:i].strip()
                if tail or args:
                    args.append(tail)
                return args, i + 1
            paren -= 1
        elif ch == "[":
            bracket += 1
        elif ch == "]":
            bracket = max(0, bracket - 1)
        elif ch == "{":
            brace += 1
        elif ch == "}":
            brace = max(0, brace - 1)
        elif ch == "," and paren == 0 and bracket == 0 and brace == 0:
            args.append(text[start:i].strip())
            start = i + 1
        i += 1
    return [], len(text)


def parse_string_literal(expr: str) -> str | None:
    expr = expr.strip()
    if len(expr) < 2 or expr[0] not in "'\"`" or expr[-1] != expr[0]:
        return None
    if expr[0] == "`" and "${" in expr:
        return None
    if expr[0] == "`":
        body = expr[1:-1]
        return body.replace("\\`", "`").replace("\\n", "\n").replace("\\t", "\t")
    try:
        value = ast.literal_eval(expr)
        return value if isinstance(value, str) else None
    except (SyntaxError, ValueError):
        body = expr[1:-1]
        return body.replace("\\'", "'").replace('\\"', '"').replace("\\\\", "\\")


def find_calls(text: str, suffix: str) -> list[tuple[str, list[str], int, int]]:
    found: list[tuple[str, list[str], int, int]] = []
    i = 0
    while i < len(text):
        comment_end = skip_comment(text, i)
        if comment_end is not None:
            i = comment_end
            continue
        if text[i] in "'\"`":
            i = skip_quoted(text, i, text[i])
            continue
        if text[i].isalpha() or text[i] == "_":
            start = i
            j = i + 1
            while j < len(text) and (text[j].isalnum() or text[j] == "_"):
                j += 1
            name = text[start:j]
            if name in {"t", "n"} and (start == 0 or not (text[start - 1].isalnum() or text[start - 1] in "_$")):
                k = j
                while k < len(text) and text[k].isspace():
                    k += 1
                if k < len(text) and text[k] == "(":
                    args, end = split_call_arguments(text, k)
                    if end > k + 1 and args:
                        found.append((name, args, start, end))
                        i = end
                        continue
            i = j
            continue
        i += 1
    return found


def line_number(text: str, offset: int) -> int:
    return text.count("\n", 0, offset) + 1


def get_context_hint(text: str, call_line: int) -> str | None:
    lines = text.splitlines()
    idx = call_line - 2
    collected: list[str] = []
    while idx >= 0 and len(collected) < 5:
        line = lines[idx].strip()
        if not line:
            break
        if "TRANSLATORS" in line.upper():
            collected.insert(
                0,
                re.sub(
                    r"^\s*(?://|#|/\*+|<!--)\s*TRANSLATORS:?\s*",
                    "",
                    line,
                    flags=re.I,
                ).strip(" */>-"),
            )
            idx -= 1
            continue
        if collected and (
            line.startswith("//")
            or line.startswith("*")
            or line.startswith("#")
            or line.startswith("<!--")
        ):
            cleaned = re.sub(
                r"^\s*(?://|\*|#|<!--)\s?", "", line
            ).strip(" */>- ")
            collected.insert(0, cleaned)
            idx -= 1
            continue
        break
    hint = " ".join(part for part in collected if part).strip()
    return hint or None


# ---------------------------------------------------------------------------
# Pass-1 classification helpers
# ---------------------------------------------------------------------------

def classify_plural(singular: str, plural: str | None) -> str:
    """Return the Pass-1 recommendation for an n() call.

    R9 from the Nextcloud translation rules states that a plural must
    carry %n. If it does not, the call should be converted to t() with
    an undefined plural, which removes one translation key.
    """
    if plural is None:
        return "review"
    if "%n" not in singular and "%n" not in plural:
        return "convert_to_t"
    if "%n" not in singular or "%n" not in plural:
        return "review"
    return "keep"


def detect_fragments(
    messages: list[Message],
    source_by_file: dict[str, str],
) -> list[dict]:
    """Detect adjacent t() calls joined by a '+' operator only.

    A fragment looks like:
        t('agora', 'Support') + ' ' + t('agora', 'Engine')
    An array or object of independent labels does not count:
        [t('agora', 'Borda'), t('agora', 'Condorcet')]
    """
    fragments: list[dict] = []
    by_file: dict[str, list[Message]] = defaultdict(list)
    for m in messages:
        by_file[m.file].append(m)

    for file, entries in by_file.items():
        entries.sort(key=lambda m: m.start)
        source = source_by_file.get(file, "")
        for i in range(len(entries) - 1):
            a, b = entries[i], entries[i + 1]
            if not (a.start and a.end and b.start and b.end):
                continue
            between = source[a.end:b.start]

            # Strip string literals, line/block comments, and whitespace.
            cleaned = re.sub(
                r"""(['"])(?:\\.|(?!\1).)*\1""", "", between
            )
            cleaned = re.sub(r"/\*.*?\*/|//[^\n]*", "", cleaned)
            cleaned = re.sub(r"\s+", "", cleaned)
            if not cleaned:
                continue

            # Only a sequence of '+' operators qualifies as concatenation.
            if all(ch == "+" for ch in cleaned):
                fragments.append({
                    "type": "fragment_pair",
                    "file": file,
                    "line": a.line,
                    "first": a.singular,
                    "second": b.singular,
                    "message": (
                        f"Concatenation detected: "
                        f"'{a.singular}' + '{b.singular}'. "
                        "Merge into one t() call."
                    ),
                    "severity": "error",
                })
    return fragments


# ---------------------------------------------------------------------------
# Message extraction
# ---------------------------------------------------------------------------

def extract_messages(path: Path, root: Path, text: str) -> list[Message]:
    ext = path.suffix.lower()
    rel = path.relative_to(root).as_posix()
    messages: list[Message] = []
    calls_per_line: Counter[int] = Counter()
    for fn, args, start, end in find_calls(text, ext):
        if ext in {".php", ".phtml", ".inc"}:
            before = text[max(0, start - 8):start]
            if "->" not in before:
                continue
            singular = parse_string_literal(args[0]) if args else None
            plural = parse_string_literal(args[1]) if fn == "n" and len(args) > 1 else None
        else:
            app_id = parse_string_literal(args[0]) if args else None
            if app_id != APP_ID:
                continue
            singular_index = 1
            singular = parse_string_literal(args[singular_index]) if len(args) > singular_index else None
            plural = parse_string_literal(args[2]) if fn == "n" and len(args) > 2 else None
        if singular is None:
            continue
        call_line = line_number(text, start)
        context_hint = get_context_hint(text, call_line) if calls_per_line[call_line] == 0 else None
        calls_per_line[call_line] += 1

        # --- Pass-1 classification ---
        recommendation = "keep"
        r9_violation = False
        if fn == "n":
            recommendation = classify_plural(singular, plural)
            r9_violation = "%n" not in singular or (plural is not None and "%n" not in plural)

        # Vocabulary check on the singular form only; plural is derived from it.
        violations = check_term(singular)
        vocab_dicts = [asdict(v) for v in violations] if violations else None

        messages.append(Message(
            file=rel,
            line=call_line,
            function=fn,
            kind="plural" if fn == "n" else "singular",
            singular=singular,
            plural=plural,
            context_hint=context_hint,
            raw_call=" ".join(text[start:end].split())[:500],
            start=start,     
            end=end,                   
            recommended_action=recommendation,
            r9_violation=r9_violation,
            vocabulary_violations=vocab_dicts,
        ))
    return messages


# ---------------------------------------------------------------------------
# Report generation
# ---------------------------------------------------------------------------

def build_issues(messages: list[Message], fragments: list[dict]) -> list[dict]:
    issues: list[dict] = []

    for m in messages:
        # R9: n() without %n -> convert to t()
        if m.r9_violation:
            issues.append({
                "severity": "warning",
                "type": "plural_missing_%n",
                "file": m.file,
                "line": m.line,
                "message": (
                    f"Plural call for '{m.singular}' lacks %n in both forms. "
                    "Convert to t() with an undefined plural."
                ),
                "recommended_action": "convert_to_t",
                "source": m.singular,
            })

        # Vocabulary violations
        for v in m.vocabulary_violations or []:
            issues.append({
                "severity": v["severity"],
                "type": "vocabulary_violation",
                "file": m.file,
                "line": m.line,
                "message": v["message"],
                "source": m.singular,
                "term": v["term"],
                "expected": v["expected"],
            })

        # Single-word ambiguous terms need a TRANSLATORS hint
        if (
            m.singular in REQUIRES_TRANSLATORS_HINT
            and not m.context_hint
        ):
            issues.append({
                "severity": "warning",
                "type": "missing_translators_hint",
                "file": m.file,
                "line": m.line,
                "message": (
                    f"'{m.singular}' is a single-word term from the 1.8.0 "
                    "vocabulary and needs an adjacent TRANSLATORS hint."
                ),
                "source": m.singular,
            })

    issues.extend(fragments)
    return issues


def render_report(
    root: Path,
    messages: list[Message],
    source_files: list[str],
    issues: list[dict],
    fragments: list[dict],
) -> str:
    counts = Counter(m.kind for m in messages)
    r9_count = sum(1 for m in messages if m.r9_violation)
    vocab_count = sum(1 for i in issues if i["type"] == "vocabulary_violation")
    fragment_count = len(fragments)
    hint_count = sum(1 for i in issues if i["type"] == "missing_translators_hint")

    lines = [
        "# Agora translation audit – Pass 1 (analysis)",
        "",
        f"**Repository:** `{root}`  ",
        "**Application ID:** `agora`  ",
        "**Mode:** read-only analysis; no source files modified",
        "",
        "> Pass 1 classifies strings so that Pass 2 can act on them. "
        "It does not rewrite anything.",
        "",
        "## Summary",
        "",
        f"- Scanned source files: **{len(source_files)}**",
        f"- Extracted translation calls: **{len(messages)}** "
        f"({counts.get('singular', 0)} singular, {counts.get('plural', 0)} plural)",
        f"- R9 candidates (n() → t()): **{r9_count}**",
        f"- Vocabulary violations: **{vocab_count}**",
        f"- Fragment candidates: **{fragment_count}**",
        f"- Missing TRANSLATORS hints: **{hint_count}**",
        "",
        "## Findings",
        "",
    ]

    if not issues:
        lines.append("No Pass-1 findings.")
    else:
        for issue in issues:
            loc = f"`{issue['file']}:{issue.get('line', '')}`"
            lines.append(
                f"- **{issue['severity'].upper()} — {issue['type']}** "
                f"{loc}: {issue['message']}  "
            )
            if issue.get("source"):
                lines.append(f"  Source: `{issue['source']}`")
            if issue.get("recommended_action"):
                lines.append(f"  Action: `{issue['recommended_action']}`")

    lines += [
        "",
        "## Next step",
        "",
        "Run Pass 2 (`check_translations.py`) after applying the "
        "`convert_to_t` and vocabulary fixes. Pass 2 enforces the "
        "mechanical rules the Transifex translation team rejects.",
        "",
    ]
    return "\n".join(lines)


# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------

def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("root", nargs="?", default=".", help="Repository root")
    parser.add_argument(
        "--output",
        default="translation/analysis",
        help="Output directory (relative to root unless absolute)",
    )
    args = parser.parse_args()

    root = Path(args.root).resolve()
    if not root.is_dir():
        parser.error(f"Repository root does not exist: {root}")

    output = Path(args.output)
    if not output.is_absolute():
        output = root / output

    patterns = load_ignore_patterns(root)
    files = list(iter_source_files(root, patterns))
    all_messages: list[Message] = []
    rel_files: list[str] = []
    source_by_file: dict[str, str] = {}

    for path in files:
        rel_files.append(path.relative_to(root).as_posix())
        text = path.read_text(encoding="utf-8", errors="replace")
        all_messages.extend(extract_messages(path, root, text))
        fragments = detect_fragments(all_messages, source_by_file)  
        issues = build_issues(all_messages, fragments)

    output.mkdir(parents=True, exist_ok=True)

    payload = {
        "repository": str(root),
        "app_id": APP_ID,
        "source_files": rel_files,
        "messages": [asdict(m) for m in all_messages],
        "issues": issues,
        "summary": {
            "source_files": len(rel_files),
            "messages": len(all_messages),
            "singular": sum(1 for m in all_messages if m.kind == "singular"),
            "plural": sum(1 for m in all_messages if m.kind == "plural"),
            "r9_candidates": sum(1 for m in all_messages if m.r9_violation),
            "vocabulary_violations": sum(
                1 for i in issues if i["type"] == "vocabulary_violation"
            ),
            "fragment_candidates": len(fragments),
            "missing_hints": sum(
                1 for i in issues if i["type"] == "missing_translators_hint"
            ),
        },
    }

    (output / "pass1-analysis.json").write_text(
        json.dumps(payload, ensure_ascii=False, indent=2) + "\n",
        encoding="utf-8",
    )
    (output / "pass1-report.md").write_text(
        render_report(root, all_messages, rel_files, issues, fragments),
        encoding="utf-8",
    )

    print(
        f"Pass 1: scanned {len(rel_files)} files, "
        f"extracted {len(all_messages)} calls, "
        f"{payload['summary']['r9_candidates']} R9 candidates, "
        f"{payload['summary']['vocabulary_violations']} vocabulary violations."
    )
    print(f"Report written to: {output / 'pass1-report.md'}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
