# Agora 1.8.0 TypeScript domain-model review for translators

## Scope and evidence

Reviewed source excerpts supplied in the conversation:

- `src/Types/inquiry.types.ts`
- `src/Types/votingType.ts`
- `src/Types/option.types.ts`
- `src/Types/inquiryGroups.types.ts`

Not supplied and therefore not audited here:

- `src/Types/support.types.ts`
- `src/Types/user.types.ts`
- any dedicated participation/eligibility type not included in the excerpts
- runtime access-control, visibility, permission and participation implementations
- every other file under `src/Types/`

This is a semantic review of the supplied declarations, not a full checkout audit. It does not establish that every type is used consistently at runtime.

## 1. Visibility is not a shared enum

| Object | Declaration | Values |
|---|---|---|
| Inquiry | `VisibilityType` | `private`, `groups`, `participants`, `everyone`, `users` |
| Option | `OptionConfiguration.visibility` | `private`, `everyone`, `groups`, `participants` |
| InquiryGroup | `VisibilityInquiryGroupType` | `private`, `groups`, `users`, `everyone` |

Configuration fields:

- `InquiryConfiguration`: `visibility`, `visibilityGroups`, `visibilityUsers`
- `OptionConfiguration`: `visibility` (no explicit group/user lists in the supplied interface)
- `InquiryGroupConfiguration`: `visibility`, `visibilityGroups`, `visibilityUsers`

**Translation implication:** don't document a single universal list. In particular, don't add `users` to Option's declared visibility union or `participants` to InquiryGroup's union based on the other entity types.

## 2. Participation audience is an additional concept

The maintainer clarified that the participation audience includes `everyone`, `users`, `groups` and `lottery`, and that Inquiry/Option visibility set to `participants` follows that audience, including lottery-selected participants.

The supplied excerpts do not define this as a dedicated TypeScript union. The glossary marks it as maintainer-provided domain guidance rather than code-verified enum membership. A full review should inspect the actual participation type and its configuration/validation implementation.

## 3. Inquiry, Option and Group are separate object models

- `Inquiry` has owner, owned group, parent/children, category/location references, options/inquiry groups, configuration, status, permissions and current-user state.
- `Option` has `targetId`, `parentId`, type/family, title/text, owner, configuration, permissions, status, children and inquiry metadata.
- `InquiryGroup` has parent, inquiry IDs, child IDs, owner, configuration, status, permissions and UI architecture.
- `InquiryGroupType` and `InquiryType` describe definitions/templates, not instances.
- `OptionGroup` is a store collection of options; `OptionFamily` is classification/configuration metadata.

**Translation implication:** short labels like `Group`, `Type`, `Family`, `Option` and `Status` require screen/action context.

## 4. Support and voting model

`votingType.ts` declares:

- `SupportFeature`: `binary`, `ternary`, `reaction`, `star`, `score`, `majority_judgment`, `approval_delib`, `none`.
- `VotingEngine = SupportFeature`.
- `EngineDefinition`, with fields including `label`, `description`, `voteScope`, `inputModel`, `supportFeature`, `constraints`, recommended views and configuration schema.
- `ENGINE_DEFINITIONS` registry keys including `binary`, `ternary`, `star`, `score`, `majority_judgment`, `approval`, `ranking`, `borda`, `condorcet`, `approval_delib`, `quadratic`, `token_weighted`, `phased_voting`, `reaction` and `none`.
- `SupportData`, which stores inquiry/option/user associations, a value and optional metadata such as reaction, weight, delegation, proof and comment.
- `SupportResultData`, a union of method-specific result structures.

### Type consistency issue for maintainers

The alias `VotingEngine = SupportFeature` limits the type to the `SupportFeature` union (eight values), while the `ENGINE_DEFINITIONS` registry has more keys, including `approval`, `ranking`, `borda`, `condorcet`, `quadratic`, `token_weighted` and `phased_voting`.

Further, `isValidSupportFeature()` checks `Object.keys(ENGINE_DEFINITIONS)` but declares the type predicate `feature is SupportFeature`. Registry keys outside the `SupportFeature` union can therefore pass the runtime check while not being represented by that type. This is a real type-model inconsistency in the supplied source excerpt and should be checked by the maintainer. Do not use the alias as evidence that all registry keys are one identical UI concept.

`InquiryConfiguration` and `InquiryGroupConfiguration` import `SupportEngine` from `support.types.ts`. That type was not supplied, so its relationship to `SupportFeature`, `VotingEngine` and `EngineDefinition` remains unresolved here.

## 5. Related voting concepts that translators should not conflate

| Type | What it describes | Not the same as |
|---|---|---|
| `Phase` / `InquiryMode` | `deliberative`, `voting`, `hybrid`, `filtration`, `progressive`, `liquid` | an input control or view |
| `VoteScope` | `per_option`, `cross_option`, `flex`, `none` | voting method name |
| `InputModel` | `scalar`, `selection`, `ranking`, `allocation`, `reaction`, `flex` | layout/view mode |
| `OptionViewMode` | list/grid/kanban/checkbox/radio/slider/etc. presentation | input model or voting method |
| `OptionType` | text/date/location/user/group/file/link/number/boolean/color/image content kind | OptionViewMode |
| `VotingOptions` | nested method-specific configuration such as scales, grades, ranking, approval, quadratic, token-weighted, phased, quorum and UI settings | the visible option/contribution itself |

## 6. Status models are independent

The supplied files contain separate status families:

- Inquiry moderation: `draft`, `pending`, `accepted`, `rejected`.
- Inquiry workflow: `draft`, `waiting_approval`, `active`, `closed`, `rejected`.
- Publication: `draft`, `pending`, `published`, `archived`, `deleted`.
- Option: `draft`, `published`, `archived`, `deleted`, with extensible string values.
- InquiryGroup: `draft`, `active`, `archived`, `closed`, `completed`, `suspended`, `canceled`.
- Family-defined status: dynamic `value`, `label`, optional `color`.

**Translation implication:** use qualified labels where possible (`Publication status`, `Moderation status`, `Option status`, `Group status`) rather than an unqualified `Status` if the UI context is otherwise unclear.

## 7. Recommended follow-up source files

To finish the semantic review of `src/Types/`, obtain:

1. `support.types.ts` — essential to define `SupportEngine` and `SupportResult` and reconcile the voting aliases.
2. `user.types.ts` — needed to describe user/account/role fields accurately.
3. Any participation type/configuration file — needed to verify the participation audience and `lottery` semantics from code rather than maintainer explanation alone.
4. Any type barrel/index files — to identify exported aliases and whether duplicated type declarations are intentional.

After that, compare type declarations with the runtime configuration managers and access/permission services. Type names alone do not prove access-control behavior.
