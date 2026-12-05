"""Controlled vocabulary for Agora 1.8.0 translation audit.

This file is the single source of truth for how terms are spelled in
user-facing source strings. Both the analysis (Pass 1) and correction
(Pass 2) scripts import this module so they never drift apart.

Nextcloud reference:
https://docs.nextcloud.com/server/latest/developer_manual/basics/translations.html
"""

from __future__ import annotations
from dataclasses import dataclass
from typing import Literal

APP_ID = "agora"

# The exact display form that must appear inside t()/n() calls.
VOCABULARY: dict[str, str] = {
    "inquiry": "Inquiry",
    "inquiries": "Inquiries",
    "inquiry_group": "InquiryGroup",
    "experience": "Experience",
    "visibility": "Visibility",
    "participation": "Participation",
}

# Terms that are ambiguous out of context and therefore require an
# adjacent TRANSLATORS hint according to the Nextcloud writing guide.
REQUIRES_TRANSLATORS_HINT: set[str] = {
    "Inquiry",
    "Inquiries",
    "InquiryGroup",
    "Experience",
    "Visibility",
    "Participation",
}

# Lowercase forms that are almost certainly identifiers or data keys
# and must never appear as the first argument of a t()/n() call.
FORBIDDEN_IN_TRANSLATION_CALL: set[str] = {
    "inquiry",
    "inquiries",
    "inquirygroup",
    "experience",
    "visibility",
    "participation",
}

# Terms that are allowed to have a plural form with %n.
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
    """Return vocabulary violations for a single user-facing string.

    Rules:
      * If the WHOLE value is a vocabulary term (any case), it must match
        the canonical spelling exactly. All-lowercase becomes an ERROR
        (almost certainly an identifier leaked into a t() call); other
        case drift becomes a WARNING.
      * The exact string 'Inquiry Group' is an ERROR. A longer phrase
        such as 'Inquiry Group Types' is only a WARNING, because the
        compound noun may be intentional.
    """
    violations: list[VocabularyViolation] = []
    stripped = value.strip()
    lowered = stripped.casefold()

    for key, canonical in VOCABULARY.items():
        if lowered == key:
            if stripped != canonical:
                # all-lowercase -> identifier; wrong case -> warning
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

