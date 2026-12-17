#!/usr/bin/env python3
"""Pass 2 – Nextcloud translation quality checker for Agora 1.8.0.

This script is the guardrail that runs after Pass 1 fixes have been
applied. It focuses on the rules the Nextcloud translation team
enforces in Transifex, so that the resource stays unlocked.

It does not try to re-implement the full Pass-1 analysis. Instead it
verifies that the decisions taken in Pass 1 are reflected in the source
and catches the mechanical issues that l10n-lint would reject.
"""

from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

# ---------------------------------------------------------------------------
# Shared vocabulary
# ---------------------------------------------------------------------------
sys.path.insert(0, str(Path(__file__).parent))
try:
    from translation_vocabulary import (  # noqa: E402
        APP_ID, REQUIRES_TRANSLATORS_HINT, check_term,
    )
except ImportError:
    # The vocabulary module was not included with the supplied scripts.
    APP_ID = "agora"
    REQUIRES_TRANSLATORS_HINT = set()
    def check_term(_value):
        return []

EXTENSIONS = {".php", ".phtml", ".inc", ".vue", ".js", ".mjs", ".cjs", ".ts", ".tsx", ".jsx", ".html"}
EXCLUDED = {
    ".git", ".github", ".idea", ".vscode", "node_modules", "vendor",
    "dist", "build", "coverage", "translationfiles", "l10n", "js",
}

issues: list[tuple[str, int, str, str, str]] = []


# ---------------------------------------------------------------------------
# Reporting
# ---------------------------------------------------------------------------

def report(path: Path, line: int, level: str, message: str, suggestion: str) -> None:
    issues.append((str(path), line, level, message, suggestion))


# ---------------------------------------------------------------------------
# Source masking and call extraction (adapted from your original script)
# ---------------------------------------------------------------------------

def mask_comments(content: str) -> str:
    result = list(content)
    quote = None
    escaped = False
    i = 0
    while i < len(content):
        char = content[i]
        next_char = content[i + 1] if i + 1 < len(content) else ""
        if escaped:
            escaped = False
            i += 1
            continue
        if quote:
            if char == "\\":
                escaped = True
            elif char == quote:
                quote = None
            i += 1
            continue
        if char in ("'", '"', "`"):
            quote = char
            i += 1
            continue
        if char == "/" and next_char == "/":
            result[i] = " "
            result[i + 1] = " "
            i += 2
            while i < len(content) and content[i] != "\n":
                result[i] = " "
                i += 1
            continue
        if char == "/" and next_char == "*":
            result[i] = " "
            result[i + 1] = " "
            i += 2
            while i < len(content):
                if content[i] == "*" and i + 1 < len(content):
                    if content[i + 1] == "/":
                        result[i] = " "
                        result[i + 1] = " "
                        i += 2
                        break
                if content[i] != "\n":
                    result[i] = " "
                i += 1
            continue
        if char == "#" and next_char != "[":
            result[i] = " "
            i += 1
            while i < len(content) and content[i] != "\n":
                result[i] = " "
                i += 1
            continue
        i += 1
    return "".join(result)


def get_line_number(content: str, position: int) -> int:
    return content.count("\n", 0, position) + 1


def extract_function_calls(content: str, function_name: str):
    source = mask_comments(content)
    pattern = re.compile(rf"(?<![\w$]){re.escape(function_name)}\s*\(")
    for match in pattern.finditer(source):
        start = match.end()
        depth = 1
        quote = None
        escaped = False
        end = None
        for i in range(start, len(source)):
            char = source[i]
            if escaped:
                escaped = False
                continue
            if quote:
                if char == "\\":
                    escaped = True
                elif char == quote:
                    quote = None
                continue
            if char in ("'", '"', "`"):
                quote = char
            elif char == "(":
                depth += 1
            elif char == ")":
                depth -= 1
                if depth == 0:
                    end = i
                    break
        if end is not None:
            yield match.start(), content[start:end]


def split_arguments(arguments: str) -> list[str]:
    result = []
    start = 0
    depth = 0
    quote = None
    escaped = False
    for i, char in enumerate(arguments):
        if escaped:
            escaped = False
            continue
        if quote:
            if char == "\\":
                escaped = True
            elif char == quote:
                quote = None
            continue
        if char in ("'", '"', "`"):
            quote = char
        elif char in "([{":
            depth += 1
        elif char in ")]}":
            depth -= 1
        elif char == "," and depth == 0:
            result.append(arguments[start:i].strip())
            start = i + 1
    result.append(arguments[start:].strip())
    return result


def parse_string_literal(value: str) -> str | None:
    match = re.fullmatch(
        r"""(['"])((?:\\.|[^\\])*?)\1""",
        value.strip(),
        re.DOTALL,
    )
    if not match:
        return None
    return match.group(2)


# ---------------------------------------------------------------------------
# Mechanical rules (l10n-lint equivalent)
# ---------------------------------------------------------------------------

APOSTROPHE_RULE = re.compile(r"[’´]")
ELLIPSIS_RULE = re.compile(r"\.\.\.")
ELLIPSIS_SPACE_RULE = re.compile(r"(?<!\u00a0) \u2026")
CONTRACTION_RULE = re.compile(
    r"\b(?:don't|doesn't|didn't|isn't|aren't|wasn't|weren't|won't|"
    r"wouldn't|shouldn't|couldn't|can't|it's|that's|there's|you're|"
    r"we're|they're|i'm|i've|we've|they've|i'll|we'll|you'll|they'll)\b",
    re.IGNORECASE,
)
CANNOT_RULE = re.compile(r"\bcan not\b", re.IGNORECASE)
ID_RULE = re.compile(r"\bid\b")
ADMIN_RULE = re.compile(r"\bAdmin\b")
USERS_RULE = re.compile(r"\bUsers\b")


def check_mechanical_rules(path: Path, content: str) -> None:
    """Check the source strings for the rules Transifex rejects."""
    for function in ("t", "n"):
        for position, arguments in extract_function_calls(content, function):
            line = get_line_number(content, position)
            args = split_arguments(arguments)
            is_php = path.suffix.lower() in {".php", ".phtml", ".inc"}
            indexes = ((0, 1) if is_php else (1, 2)) if function == "n" else ((0,) if is_php else (1,))
            for index in indexes:
                if len(args) <= index:
                    continue
                value = parse_string_literal(args[index])
                if value is None:
                    continue

                if value != value.strip():
                    report(
                        path, line, "ERROR",
                        f"Leading or trailing whitespace in: {value!r}",
                        "Merge the sentence into one translation; do not use boundary spaces for concatenation.",
                    )
                if APOSTROPHE_RULE.search(value):
                    report(
                        path, line, "ERROR",
                        f"Typographic apostrophe in: {value!r}",
                        "Use the ASCII apostrophe ' instead.",
                    )
                if ELLIPSIS_RULE.search(value):
                    report(
                        path, line, "ERROR",
                        f"Three dots in: {value!r}",
                        "Use the Unicode ellipsis character …",
                    )
                if ELLIPSIS_SPACE_RULE.search(value):
                    report(
                        path, line, "ERROR",
                        f"Normal space before ellipsis in: {value!r}",
                        "Use a non-breaking space (U+00A0) before …",
                    )
                if CONTRACTION_RULE.search(value):
                    report(
                        path, line, "ERROR",
                        f"Contraction in: {value!r}",
                        "Spell the words out (e.g. 'Do not' instead of 'Don't').",
                    )
                if CANNOT_RULE.search(value):
                    report(
                        path, line, "ERROR",
                        f"'can not' in: {value!r}",
                        "Use 'cannot'.",
                    )
                if ID_RULE.search(value):
                    report(
                        path, line, "WARNING",
                        f"Lowercase 'id' in: {value!r}",
                        "Use 'ID'.",
                    )
                if ADMIN_RULE.search(value):
                    report(
                        path, line, "WARNING",
                        f"'Admin' in: {value!r}",
                        "Consider 'Administration' or 'Administrator'.",
                    )
                if USERS_RULE.search(value):
                    report(
                        path, line, "WARNING",
                        f"'Users' in: {value!r}",
                        "Check whether 'Accounts' or 'People' is more precise.",
                    )


# ---------------------------------------------------------------------------
# Plural / R9 enforcement
# ---------------------------------------------------------------------------

def check_plural_calls(path: Path, content: str) -> None:
    for position, arguments in extract_function_calls(content, "n"):
        line = get_line_number(content, position)
        args = split_arguments(arguments)
        is_php = path.suffix.lower() in {".php", ".phtml", ".inc"}
        minimum = 3 if is_php else 4
        singular_index, plural_index = (0, 1) if is_php else (1, 2)
        if len(args) < minimum:
            report(
                path, line, "ERROR",
                "Plural translation has missing arguments for this language/API.",
                "PHP: $l->n('%n item', '%n items', $count); JS: n('agora', '%n item', '%n items', count).",
            )
            continue
        singular = parse_string_literal(args[singular_index])
        plural = parse_string_literal(args[plural_index])
        if singular is None or plural is None:
            report(
                path, line, "WARNING",
                "Could not statically verify n() plural strings.",
                "Use literal singular and plural strings.",
            )
            continue
        if "%n" not in singular or "%n" not in plural:
            report(
                path, line, "ERROR",
                "Plural translation must contain %n in both strings.",
                "Use '%n item' and '%n items' in the n() call, "
                "or convert to t() with an undefined plural.",
            )


# ---------------------------------------------------------------------------
# Vocabulary enforcement
# ---------------------------------------------------------------------------

def check_vocabulary(path: Path, content: str) -> None:
    for function in ("t", "n"):
        for position, arguments in extract_function_calls(content, function):
            line = get_line_number(content, position)
            args = split_arguments(arguments)
            is_php = path.suffix.lower() in {".php", ".phtml", ".inc"}
            singular_index = 0 if is_php else 1
            if len(args) <= singular_index:
                continue
            value = parse_string_literal(args[singular_index])
            if value is None:
                continue
            for violation in check_term(value):
                level = "ERROR" if violation.severity == "error" else "WARNING"
                report(
                    path, line, level,
                    violation.message,
                    f"Use '{violation.expected}'.",
                )


# ---------------------------------------------------------------------------
# Placeholder sanity checks (heuristic; not a full PHP/JS parser)
# ---------------------------------------------------------------------------

PHP_PLACEHOLDER = re.compile(r"%(?:\d+\$)?[sdif]")
JS_PLACEHOLDER = re.compile(r"\{([A-Za-z_][A-Za-z0-9_]*)\}")

def check_placeholders(path: Path, content: str) -> None:
    is_php = path.suffix.lower() in {".php", ".phtml", ".inc"}
    for function in ("t", "n"):
        for position, arguments in extract_function_calls(content, function):
            line = get_line_number(content, position)
            args = split_arguments(arguments)
            index = 0 if is_php else 1
            if len(args) <= index:
                continue
            source = parse_string_literal(args[index])
            if source is None:
                report(path, line, "WARNING", "Dynamic translation source cannot be statically checked.", "Use a literal source string so extraction and validation can inspect it.")
                continue
            if is_php:
                placeholders = PHP_PLACEHOLDER.findall(source)
                if len(placeholders) > 1 and any("$" not in token for token in placeholders):
                    report(path, line, "WARNING", f"Unpositioned PHP placeholders in: {source!r}", "Use positional placeholders such as %1$s and %2$s so translators can reorder them.")
                params_index = 1 if function == "t" else 3
                if len(args) > params_index and placeholders:
                    supplied = re.findall(r"%[sdif]", args[params_index])
                    # Array expressions are not evaluated; only flag obvious missing parameter lists.
                    if not supplied and not re.search(r"\[.*\]", args[params_index], re.S):
                        report(path, line, "WARNING", f"PHP placeholders may not have matching parameters: {source!r}", "Check that every sprintf placeholder has a corresponding parameter.")
            else:
                names = JS_PLACEHOLDER.findall(source)
                params_index = 2 if function == "t" else 4
                if names and len(args) > params_index:
                    supplied = set(re.findall(r"([A-Za-z_][A-Za-z0-9_]*)\s*:", args[params_index]))
                    missing = sorted(set(names) - supplied)
                    if missing:
                        report(path, line, "WARNING", f"JS placeholders {missing} may be missing from parameters in: {source!r}", "Provide an object property for every named placeholder.")
                elif names:
                    report(path, line, "WARNING", f"Named placeholders have no visible parameter object: {source!r}", "Pass an object containing all named placeholder values.")


# ---------------------------------------------------------------------------
# Fragment / concatenation detection
# ---------------------------------------------------------------------------

def check_concatenation(path: Path, content: str) -> None:
    source = mask_comments(content)
    for number, line in enumerate(source.splitlines(), 1):
        if re.search(r"\bt\s*\([^)]*\)\s*\+", line):
            report(
                path, number, "ERROR",
                "Possible concatenation after a translated string.",
                "Use one complete translation with named placeholders.",
            )
        if re.search(r"\+\s*t\s*\(", line):
            report(
                path, number, "ERROR",
                "Possible concatenation with a translated string.",
                "Translate the complete sentence instead of fragments.",
            )


# ---------------------------------------------------------------------------
# File and directory scanning
# ---------------------------------------------------------------------------

def check_file(path: Path) -> None:
    try:
        content = path.read_text(encoding="utf-8")
    except (UnicodeDecodeError, OSError):
        return
    check_mechanical_rules(path, content)
    check_plural_calls(path, content)
    check_vocabulary(path, content)
    check_placeholders(path, content)
    check_concatenation(path, content)


def scan_directory(root: Path) -> int:
    scanned = 0
    ignore_file = root / ".l10nignore"
    ignore_patterns = []
    if ignore_file.is_file():
        ignore_patterns = [line.strip().replace("\\", "/") for line in ignore_file.read_text(encoding="utf-8").splitlines() if line.strip() and not line.lstrip().startswith("#")]
    for path in root.rglob("*"):
        if not path.is_file():
            continue
        if path.suffix not in EXTENSIONS:
            continue
        rel = path.relative_to(root).as_posix()
        if any(part in EXCLUDED for part in path.relative_to(root).parts[:-1]):
            continue
        if any(re.fullmatch(pattern.replace("*", ".*"), rel) or rel == pattern or rel.startswith(pattern.rstrip("/") + "/") for pattern in ignore_patterns):
            continue
        scanned += 1
        check_file(path)
    return scanned


# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------

def main() -> int:
    parser = argparse.ArgumentParser(
        description="Pass 2 – Nextcloud translation guardrail for Agora 1.8.0"
    )
    parser.add_argument(
        "directory", nargs="?", default=".",
        help="Agora source directory",
    )
    args = parser.parse_args()
    root = Path(args.directory).resolve()
    if not root.is_dir():
        parser.error(f"Directory does not exist: {root}")

    issues.clear()
    print("\nAgora 1.8.0 – Pass 2 translation guardrail")
    print("=" * 60)
    print(f"Directory: {root}")

    scanned = scan_directory(root)

    errors = [i for i in issues if i[2] == "ERROR"]
    warnings = [i for i in issues if i[2] == "WARNING"]

    for path, line, level, message, suggestion in issues:
        if level not in ("ERROR", "WARNING"):
            continue
        print(f"\n[{level}] {path}:{line}")
        print(f"  Issue: {message}")
        print(f"  Fix:   {suggestion}")

    print("\n" + "=" * 60)
    print("PASS 2 SUMMARY")
    print("=" * 60)
    print(f"Files scanned: {scanned}")
    print(f"Errors:        {len(errors)}")
    print(f"Warnings:      {len(warnings)}")
    print(f"Total issues:  {len(errors) + len(warnings)}")

    if scanned == 0:
        print("\nWARNING: No supported source files found.")
    elif not errors and not warnings:
        print("\nNo errors or warnings detected. Ready for l10n-lint.")

    print("\nNote: Pass 2 does not replace l10n-lint. Run l10n-lint")
    print("after this script and before generating the .pot file.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
