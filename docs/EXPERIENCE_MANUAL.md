# Agora Experience Manual

> Audience: end users · group admins · instance admins
> Scope: the 7 experiences defined in `composables/useExperience.ts`
> and the architectures defined in `composables/experienceArchitecture.ts`.

---

## Table of contents

1. [For end users](#1-for-end-users)
2. [For group admins](#2-for-group-admins)
3. [For instance admins](#3-for-instance-admins)
4. [Reducing `homeDefaults.ts` (step-by-step)](#4-reducing-homedefaultsts-step-by-step)
5. [Appendix: validation checklist](#5-appendix-validation-checklist)

---

## 1. For end users

### 1.1 What is an "Experience"?

An **Experience** is how the same group content is presented. The data
(groups, inquiries, options, messages) is identical — only the layout,
display style and available tools change. Your group admin picks a
default, but you can switch at any time without losing data.

| Experience      | Question it answers                                  | Typical use                                       |
|-----------------|------------------------------------------------------|---------------------------------------------------|
| `home`          | "What can I do today?"                               | Instance landing page (no group context)          |
| `dashboard`     | "What is happening here and where can I go?"         | Group overview: stats, activity, featured         |
| `social`        | "What are others thinking?"                          | Feed of recent inquiries, trending, featured      |
| `marketplace`   | "What is available?"                                 | Search + filters + result cards                   |
| `wiki`          | "What does this information mean / contain?"         | Tree navigation + readable page                   |
| `decision_room` | "How do we decide?"                                  | Inquiry list + debate + vote + discussion         |
| `classic`       | "Default view"                                       | Plain list of inquiries                           |

### 1.2 Switching experience

- The experience lives in the URL: `?experience=wiki`.
- Switching resets `display` to that experience's `defaultDisplay`
  but **keeps** the group slug and any active search `?q=`.
- `home` is **not** offered inside a group (see
  `getAvailableExperiences()` in `useExperience.ts`).

### 1.3 Switching display mode

Inside an experience, some zones can render inquiries as `list`,
`cards`, `feed`, `tree`, `timeline`, `kanban`. Only displays listed in
`EXPERIENCE_DEFINITIONS[exp].allowedDisplays` are legal. Picking an
illegal display is a silent no-op (DEV console warning).

### 1.4 Tools

Tools (`vote`, `timeline`, `kanban`, `debate`, `consensus`, `structure`,
`search`) are only enabled if they appear in
`EXPERIENCE_DEFINITIONS[exp].allowedTools`. A tool tab replaces the
whole zone layout with a single full-page tool view; **Overview**
restores the experience layout.

### 1.5 Two-click interaction

Zones with `interaction.action: "select"` use a two-phase click:

1. **First click** → selects the item; all zones with scope
   `selected_inquiry` / `selected_group` refresh.
2. **Second click** on the same item → executes `interaction.target`
   (`page`, `panel`, `modal`, `dialog`).

This is why the Decision Room's left list selects while the debate/vote
panes update in place.

### 1.6 Empty states

Every zone distinguishes:

- **No selection yet** — "Select an inquiry to see its options."
- **Selection has no data** — "No options yet."

If a zone has `display.options.hideWhenEmpty: true`, it disappears
entirely instead of showing an empty card.

---

## 2. For group admins

### 2.1 What you control

1. **Default experience** → `uiConfig.defaultExperience`.
2. **Custom architecture** → `uiConfig.displayArchitecture`. It is only
   applied when the active experience equals `defaultExperience`;
   otherwise the global architecture from `experienceArchitecture.ts`
   is used.
3. **Home section order / visibility** (global `home` only) →
   `homeConfig.sections` and `homeConfig.sectionLabels`.

### 2.2 Validation rules (`validateUIDefinition`)

The validator enforces:

- `experience` ∈ the 7 keys.
- `context.type` ∈ `{group, inquiry}`; `context.selection` ∈
  `{selected, current, all}`.
- `layout.type === "grid"` requires `columns ≥ 1` and `rows ≥ 1`.
- Every `zone.content` ∈ `CONTENT_VALUES`.
- Every `zone.scope.source` ∈ `VALID_SOURCES_BY_CONTENT[content]`
  (e.g. `options` only allows `selected_inquiry`).
- Every `zone.display.type` ∈ `VALID_DISPLAYS_BY_CONTENT[content]`
  (e.g. `hero` → `banner` only, `search` → `search_bar` only).
- `display.type === "tool"` requires `display.tool`, and
  `display.tool` ∈ `VALID_TOOLS_BY_CONTENT[content]`.
- `interaction.action` / `interaction.target` ∈ their vocabularies.
- **Grid bounds**: `row + rowSpan - 1 ≤ layout.rows` and
  `column + columnSpan - 1 ≤ layout.columns`.

Run the validator on the admin form submit and render `errors[]`
verbatim — it is designed to be user-readable.

### 2.3 Grid positioning cheat sheet

```ts
position: {
  row: number,           // 1-based
  column: number,        // 1-based
  rowSpan?: number,      // default 1
  columnSpan?: number,   // default 1
}
