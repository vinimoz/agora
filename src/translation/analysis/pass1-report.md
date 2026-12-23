# Agora translation audit – Pass 1 (analysis)

**Repository:** `/var/www/nextcloud/apps/agora/src`  
**Application ID:** `agora`  
**Mode:** read-only analysis; no source files modified

> Pass 1 classifies strings so that Pass 2 can act on them. It does not rewrite anything.

## Summary

- Scanned source files: **725**
- Extracted translation calls: **3247** (3232 singular, 15 plural)
- R9 candidates (n() → t()): **4**
- Vocabulary violations: **0**
- Fragment candidates: **0**
- Missing TRANSLATORS hints: **8**

## Findings

- **WARNING — missing_translators_hint** `components/Actions/modules/ActionInquiryUnified.vue:386`: 'Inquiry' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Inquiry`
- **WARNING — plural*missing*%n** `components/FamilyLayouts/FamilyLayoutVote.vue:20`: Plural call for '{count} method' lacks %n in both forms. Convert to t() with an undefined plural.  
  Source: `{count} method`
  Action: `convert_to_t`
- **WARNING — plural*missing*%n** `components/FamilyLayouts/FamilyLayoutVote.vue:54`: Plural call for '{answered} of {total} answered' lacks %n in both forms. Convert to t() with an undefined plural.  
  Source: `{answered} of {total} answered`
  Action: `convert_to_t`
- **WARNING — plural*missing*%n** `components/FamilyLayouts/FamilyLayoutVote.vue:204`: Plural call for '{count} vote' lacks %n in both forms. Convert to t() with an undefined plural.  
  Source: `{count} vote`
  Action: `convert_to_t`
- **WARNING — missing_translators_hint** `components/SideBar/SideBarTabAccess.vue:714`: 'Visibility' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Visibility`
- **WARNING — missing_translators_hint** `components/SideBar/SideBarTabAccess.vue:771`: 'Participation' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Participation`
- **WARNING — missing_translators_hint** `components/SideBar/SideBarTabAccessInquiryGroup.vue:602`: 'Visibility' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Visibility`
- **WARNING — missing_translators_hint** `components/SideBar/SideBarTabAccessInquiryGroup.vue:682`: 'Participation' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Participation`
- **WARNING — missing_translators_hint** `components/Vote/VoteHeader.vue:442`: 'Inquiry' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Inquiry`
- **WARNING — plural*missing*%n** `lib/Model/Mail/ConfirmationMail.php:54`: Plural call for 'Confirmed option:' lacks %n in both forms. Convert to t() with an undefined plural.  
  Source: `Confirmed option:`
  Action: `convert_to_t`
- **WARNING — missing_translators_hint** `lib/Provider/SearchProvider.php:68`: 'Inquiries' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Inquiries`
- **WARNING — missing_translators_hint** `stores/inquiries.ts:51`: 'Visibility' is a single-word term from the 1.8.0 vocabulary and needs an adjacent TRANSLATORS hint.  
  Source: `Visibility`

## Next step

Run Pass 2 (`check_translations.py`) after applying the `convert_to_t` and vocabulary fixes. Pass 2 enforces the mechanical rules the Transifex translation team rejects.
