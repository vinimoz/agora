# Translating Agora

Thank you for helping translate **Agora**, a Nextcloud application for proposals, consultations, debates, petitions, projects and other structured activities. Agora supports different organizational contexts and decision-making approaches, so context matters: the same English word can describe different objects or actions in different parts of the interface.

Start with [`GLOSSARY.md`](GLOSSARY.md). It explains the domain concepts represented by the supplied Agora 1.8.0 TypeScript definitions. The glossary is a semantic guide, not a word-for-word dictionary. A natural translation in your language is more important than copying English word order.

## 1. Important terminology

Some English terms are especially context-sensitive:

- **Inquiry** is Agora's generic central item. It is not always a question, survey or consultation.
- **InquiryGroup** is a container for inquiries and child groups. It is not a Nextcloud user group.
- **Option** is a structured item associated with an inquiry. It is not always an answer or a selectable choice.
- **Family** is a classification/configuration concept. Check whether the string refers to an inquiry family or an option family.
- **Visibility** determines the configured audience for seeing an object. Its allowed values differ between Inquiry, Option and InquiryGroup.
- **Participation** describes who may take part. In Agora's clarified model, the participant audience can be everyone, selected users, selected groups or lottery-selected people. `participants` visibility follows that audience.
- **Support** is broader than a formal vote. It can refer to binary/ternary responses, reactions, ratings, scores or other support interactions.
- **Vote** refers to a formal voting action/method. Keep it distinct from a general support expression or reaction.

For the entity-specific visibility values, participation relationship and voting terminology, consult the glossary rather than assuming that similarly named settings work identically across objects.

## 2. Follow Nextcloud's translation conventions

Agora uses Nextcloud's translation infrastructure. Follow the current official [Nextcloud translations manual](https://docs.nextcloud.com/server/latest/developer_manual/basics/translations.html) and the [Nextcloud app translation setup guide](https://docs.nextcloud.com/server/latest/developer_manual/app_development/translation.html).

### JavaScript / TypeScript / Vue

Use the functions from `@nextcloud/l10n` with the app ID `agora`:

```ts
import { t, n } from '@nextcloud/l10n'

t('agora', 'Save changes')
n('agora', '%n option', '%n options', count)
t('agora', 'Welcome, {name}', { name })
```

Use descriptive placeholder names. Do not build a sentence by concatenating translated fragments.

### PHP

Use the injected `\OCP\IL10N` object:

```php
$this->l->t('Save changes');
$this->l->n('%n option', '%n options', $count);
```

Use the standard positional placeholders supported by Nextcloud/PHP when variable values are part of the message. Keep the full sentence in one translation call.

### Correct plurals

When the number changes the wording, use `n()` and include `%n` in both the singular and plural source strings:

```ts
n('agora', '%n participant', '%n participants', count)
```

Do not use plural forms without `%n`. If the UI needs an uncounted plural label, use a normal `t()` message instead. Languages can have more than two plural forms; do not attempt to encode a target language's grammar in the English source.

### Do not concatenate translated fragments

Avoid patterns such as:

```ts
// Avoid
 t('agora', 'You have ') + count + t('agora', ' votes')
```

Prefer one complete, translatable sentence with a placeholder or the appropriate plural function. Word order, grammatical case and spacing differ between languages.

## 3. Add context hints for ambiguous messages

Short messages such as `Support`, `Group`, `Status`, `Share`, `Open` and `Close` can have several meanings. Developers should add a translator comment immediately before the translation call:

```ts
// TRANSLATORS: A user expresses agreement with an inquiry; this is not technical support.
t('agora', 'Support')
```

For PHP, use the same `// TRANSLATORS` convention immediately above `$l->t()` or `$l->n()`.

For Vue templates, use an HTML comment immediately above the element containing the translation call:

```vue
<!-- TRANSLATORS: A user expresses agreement with an inquiry; this is not technical support. -->
<span>{{ t('agora', 'Support') }}</span>
```

Important Nextcloud extraction rule: a `TRANSLATORS` comment applies only to the **first translation string on the following line**. If a line contains two translation calls, only the first receives that hint. Keep one translation call per line when a context hint is needed, and give each ambiguous string its own comment.

If a source string is still unclear after reading its context and the glossary, flag it for the maintainer. Do not guess.

## 4. Nextcloud source-string style

Follow the current Nextcloud manual's recommendations:

- Use the straight ASCII apostrophe (`'`) in source strings, not typographic apostrophes (`’`) or acute accents (`´`).
- Use the Unicode ellipsis character (`…`) rather than three full stops (`...`). Use a non-breaking space before an ellipsis when it trims a sentence.
- Prefer complete forms such as `Do not`, `Will not` and `Cannot` instead of contractions.
- Use `ID` for an identifier.
- Use **Accounts** when referring to profiles/entities and **People** when referring to human beings; do not use **Users** automatically for both meanings.
- Use **Administration** for the administrative area/entity rather than **Admin**.
- Include punctuation such as colons in source labels.
- Avoid leading/trailing spaces and translated sentence fragments.

## 5. What should and should not be translated

Translate user-facing labels, messages, descriptions, instructions, button labels and status labels when they are passed through Nextcloud's translation functions.

Do not translate:

- the product name **Agora** or **Nextcloud**;
- code identifiers, TypeScript property names, API keys or database field names;
- placeholders such as `{count}`, `{name}` or `%n`;
- internal enum keys when they are displayed as raw identifiers rather than translated labels;
- established method names such as **Condorcet** or **Borda** where the target language uses the same technical name.

The same concept can have a translated user-facing label. For example, the key `majority_judgment` is an identifier, while the label `Majority Judgment` is translatable.

Some default grades are translated by Agora for display. Custom grade labels created by an organization or inquiry author are user-provided content; do not assume those custom values should be translated by the application.

## 6. How to contribute

1. Select the Agora project and your language in Transifex.
2. Read the complete English source string and any `TRANSLATORS` comment.
3. Consult [`GLOSSARY.md`](GLOSSARY.md) for domain-specific meanings.
4. Preserve every placeholder and plural marker exactly.
5. Keep terminology consistent with existing translations in your language.
6. Flag unclear, contradictory or untranslatable source strings for the maintainer, including the English string and its screen/context if known.

Translators should normally contribute through Transifex, not by editing generated `.po` or `.json` files in the application repository, unless the project maintainer requests a manual translation workflow.

## 7. Maintainer: Nextcloud / Transifex setup checklist

This section summarizes the current Nextcloud app translation documentation. It is not a claim that the `release/1.8.0` branch has already passed these checks; compare every item with the actual branch configuration.

### Community Transifex sync

The Nextcloud manual documents the following arrangement for a community app:

- `.tx/config` at the repository root, mapping `translationfiles/templates/agora.pot` to `translationfiles/<lang>/agora.po` with source language `en` and type `PO`;
- `l10n/.gitkeep` so the generated `l10n/` directory exists in Git;
- `.l10nignore` at the repository root to exclude compiled/minified JavaScript, dependencies and files that should not be scraped;
- repository write access for `@nextcloud-bot` and a request through the Nextcloud translation process, if community sync is being requested;
- optional `.tx/backport` to control the branches receiving translation updates.

The official docs also describe the following validation command after cloning `nextcloud/docker-ci`:

```bash
bash translations/validateSyncSetup.sh Owner Repository
```

The `Owner` and `Repository` arguments must match the actual GitHub repository.

### Manual translation tooling

For manual gettext extraction/conversion, the Nextcloud manual documents:

```bash
translationtool.phar create-pot-files
translationtool.phar convert-po-files
```

The tool requires `gettext`. The generated POT template is stored under `translationfiles/templates/`, and language PO files under `translationfiles/<lang>/`. Check the official instructions for the exact tool version and directory conventions used by the target Nextcloud release.

### Do not confuse extraction tools

The included `scripts/audit-translations.py` is a read-only project audit helper. It is **not** Nextcloud's `translationtool.phar`, does not replace the official sync validator, and does not itself submit strings to Transifex.

## 8. Local audit helper

From a complete Agora checkout, run:

```bash
python3 translation/scripts/audit-translations.py .
```

The helper extracts common literal `t()` / `n()` calls and inspects translation files/configuration. Review its findings manually. It is a heuristic audit and must be followed by Nextcloud's official translation tooling and checks. It does not modify source strings, PO/POT files, `.tx/config` or generated `l10n` files.

## 9. Report a translation issue

When reporting a problem, include:

- the English source string;
- your target language;
- the screen/component where it appears;
- the surrounding sentence or a screenshot, if possible;
- why the wording is unclear or inconsistent;
- the relevant glossary concept, if applicable.

This allows the maintainer to decide whether to clarify the source string, add a context hint, update the glossary or correct an application concept.
