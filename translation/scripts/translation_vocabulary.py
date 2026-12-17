"""Controlled vocabulary for Agora 1.8.0 translation audit.

This file is the single source of truth for user-facing terminology.
Both audit passes import it so their vocabulary rules stay consistent.

Nextcloud reference:
https://docs.nextcloud.com/server/latest/developer_manual/basics/translations.html
"""

from __future__ import annotations

from dataclasses import dataclass
from typing import Literal

APP_ID = "agora"

VOCABULARY: dict[str, str] = {
    "inquiry": "Inquiry",
    "inquiries": "Inquiries",
    "inquiry_group": "InquiryGroup",
    "experience": "Experience",
    "visibility": "Visibility",
    "participation": "Participation",
}

REQUIRES_TRANSLATORS_HINT: set[str] = {
    "Inquiry",
    "Inquiries",
    "InquiryGroup",
    "Experience",
    "Visibility",
    "Participation",
}

FORBIDDEN_IN_TRANSLATION_CALL: set[str] = {
    "inquiry",
    "inquiries",
    "inquirygroup",
    "experience",
    "visibility",
    "participation",
}

PLURAL_CAPABLE: set[str] = {
    "Inquiry",
    "Inquiries",
    "InquiryGroup",
}


@dataclass(frozen=True)
class VocabularyViolation:
    term: str
    found: str
    expected: str
    severity: Literal["error", "warning"]
    message: str


def check_term(value: str) -> list[VocabularyViolation]:
    """Check canonical spelling of standalone controlled terms.

    Lowercase standalone terms are errors (likely identifiers leaked into
    user-facing strings); other case drift is a warning. The spaced form
    ``Inquiry Group`` is rejected as an entity name, with longer phrases
    flagged for human review.
    """
    violations: list[VocabularyViolation] = []
    stripped = value.strip()
    lowered = stripped.casefold()

    for key, canonical in VOCABULARY.items():
        if lowered == key:
            if stripped != canonical:
                severity = "error" if stripped == key else "warning"
                violations.append(VocabularyViolation(
                    term=key,
                    found=stripped,
                    expected=canonical,
                    severity=severity,
                    message=(
                        f"'{stripped}' should be '{canonical}'. "
                        "Use the canonical form for user-facing labels."
                    ),
                ))
            return violations

    if stripped == "Inquiry Group":
        violations.append(VocabularyViolation(
            term="inquiry_group",
            found=stripped,
            expected="InquiryGroup",
            severity="error",
            message="Use 'InquiryGroup' (no space) as the entity name.",
        ))
    elif "Inquiry Group" in stripped:
        violations.append(VocabularyViolation(
            term="inquiry_group",
            found=stripped,
            expected="InquiryGroup",
            severity="warning",
            message=(
                "String contains 'Inquiry Group'; confirm whether the "
                "entity name 'InquiryGroup' is intended."
            ),
        ))

    return violations
