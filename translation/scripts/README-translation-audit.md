# Agora translation audit scripts (revised)

This package contains revised versions of the two supplied scripts:

- `audit-translations(1).py` — Pass 1 extraction and analysis.
- `check_translations.py` — Pass 2 source guardrail.
- `translation_vocabulary.py` — shared Agora 1.8.0 controlled vocabulary.

## Controlled vocabulary

`translation_vocabulary.py` is included, using the exact controlled vocabulary module supplied in the conversation. Both passes load it from the same directory as the scripts.

## Usage

From the root of the Agora repository:

```bash
python3 /path/to/audit-translations\(1\).py .
python3 /path/to/check_translations.py .
```

Pass 1 writes reports to `translation/analysis/` by default. Pass 2 prints findings to stdout.

## What was corrected/added

- Pass 1 now retains each source file's contents and runs fragment detection after scanning all files.
- Pass 1 distinguishes PHP translation signatures (`$l->t(...)`, `$l->n(...)`) from JS/TS/Vue signatures (`t('agora', ...)`, `n('agora', ...)`).
- Pass 2 uses the correct PHP versus JS/TS/Vue argument positions for singulars and plurals.
- Pass 2 scans the same broad source extension set as Pass 1, including PHP templates and JS module variants.
- Pass 2 reads `.l10nignore` and respects common generated/dependency exclusions.
- Pass 2 flags leading/trailing whitespace and adds heuristic checks for named JS placeholders and reorderable PHP placeholders.

## Limitations

These are heuristic scanners, not language parsers. They can miss unusual syntax and may produce false positives. Placeholder validation is intentionally a warning-level heuristic. They do not validate translated PO/JSON files, detect all untranslated hard-coded UI text, or replace Nextcloud's own tooling.

Run the official Nextcloud translation validation workflow and `l10n-lint`/translation extraction tooling in CI as a separate gate. See:

- https://docs.nextcloud.com/server/stable/developer_manual/basics/translations.html
- https://docs.nextcloud.com/server/stable/developer_manual/app_development/translation.html
