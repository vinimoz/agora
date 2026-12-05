# Agora translation glossary

This glossary describes Agora terminology for translators. It is based on the TypeScript type definitions supplied for the `release/1.8.0` review. It is a semantic reference, not a word-for-word translation table. Translate naturally while preserving the distinctions described here.

**Important scope note:** the supplied files cover `inquiry.types.ts`, `votingType.ts`, `option.types.ts`, and `inquiryGroups.types.ts`. They do not include every file in `src/Types/`, notably `support.types.ts`, `user.types.ts`, or a dedicated participation type. Where behavior is described using the maintainer's clarification rather than a supplied type declaration, this is explicitly identified.

Code identifiers and enum values below help identify concepts. They are not necessarily visible strings and should not be translated when they appear as identifiers in code, APIs, or configuration data. Translate their user-facing labels when those labels are passed through Nextcloud's translation functions.

## 1. Core objects and hierarchy

| Term | Meaning in Agora | Translation guidance |
|---|---|---|
| **Inquiry** | The central Agora item. Its type includes a title, description, owner, parent, child inquiries, category/location references, configuration, status, permissions and current-user state. It is intentionally generic and can represent different kinds of activities or subjects. | Do not automatically translate as *question*, *survey* or *consultation*. Choose a neutral term that can cover proposals, requests, consultations, debates, petitions, projects and other configured inquiry types. |
| **Inquiry type** | A definition describing a kind of inquiry, including its family, label, fields, allowed responses, transformations and option types. | Distinguish the definition/template from an actual inquiry. |
| **Inquiry family** | A classification/configuration for inquiry types. The model includes a family type, label, description, icon, UI, features, rules, actions and statuses. | Do not translate literally as a family of people. Use a natural term for a group/class of related content types. |
| **InquiryGroup** / **Inquiry group** | A hierarchical container that can hold inquiry IDs and child group IDs. It has its own configuration, visibility, lifecycle status, permissions and UI configuration. | Make clear that this is an Agora content container, not a Nextcloud user group. Depending on the target language, *section*, *collection* or *container* may be more natural than a social *group*. |
| **Inquiry group type** | A definition for a kind of inquiry group, including label, family, allowed inquiry types, UI, features, rules, actions and root status. | Distinguish the type definition from an actual group instance. |
| **Option** | A structured child/contribution associated with an inquiry. It has its own type, family, title/text, owner, configuration, visibility, status, permissions, children and support/result state. | Do not assume it is always a selectable answer. Depending on its configured type, it can be a proposal, alternative, contribution, structured response or another item. Avoid confusing it with an application setting or preference. |
| **Option type** | A definition of an option's structure and behavior, including fields, allowed responses, comments, support feature and statuses. | Distinguish the definition from an individual option. |
| **Option family** | A classification/configuration for option types. It can define UI, features, rules, actions, statuses and the option types it contains. | Do not assume every family is a voting family. The type model allows different family keys and behavior. |
| **Option group** | A collection object used by the options store, with a name, description, family and a list of options. | Distinguish this collection from an InquiryGroup and from a Nextcloud user group. |
| **Family** | A flexible classification/configuration concept used in inquiry and option models. | Always check whether the string means InquiryFamily, OptionFamily, or a family value on an individual object. Avoid the literal family-of-people meaning. |
| **Category** | A classification reference on an inquiry. | Keep distinct from type and family. The supplied inquiry type has a `categoryId`; it does not define the full category model. |
| **Workspace** | An organizational/navigation concept used in Agora's wider interface. | The supplied type excerpts do not define a `Workspace` interface. Use context from the actual screen; do not present it as a synonym for InquiryGroup without checking. |

### Similar terms that must remain distinct

- **InquiryGroup** is a content container; a **Nextcloud group** is an account/grouping mechanism used for access control.
- **InquiryGroupType** defines a group kind; **InquiryGroup** is an instance.
- **InquiryType** defines an inquiry kind; **Inquiry** is an instance.
- **InquiryFamily** and **OptionFamily** are separate model types.
- **OptionGroup** is a collection in the options store; it is not automatically an InquiryGroup.

## 2. Visibility, access and participation

Do not describe Agora as having one universal visibility enum. The supplied type definitions declare different values for different object types.

### 2.1 Visibility values by object

| Object | Type declaration | Values |
|---|---|---|
| Inquiry | `VisibilityType` in `inquiry.types.ts` | `private`, `groups`, `participants`, `everyone`, `users` |
| Option | inline union in `OptionConfiguration` in `option.types.ts` | `private`, `everyone`, `groups`, `participants` |
| InquiryGroup | `VisibilityInquiryGroupType` in `inquiryGroups.types.ts` | `private`, `groups`, `users`, `everyone` |

These sets are not interchangeable:

- `users` is present in the Inquiry and InquiryGroup type unions, but not in the supplied Option visibility union.
- `participants` is present in the Inquiry and Option unions, but not in the supplied InquiryGroup visibility union.

Do not add values to an entity's glossary list just because another entity uses them.

### 2.2 What the configuration types establish

- `InquiryConfiguration` contains `visibility`, `visibilityGroups` and `visibilityUsers`.
- `OptionConfiguration` contains `visibility`, but the supplied interface does not expose `visibilityGroups` or `visibilityUsers` fields.
- `InquiryGroupConfiguration` contains `visibility`, `visibilityGroups` and `visibilityUsers`.

The enum declarations establish the available values. They do not, by themselves, fully explain the effective access-control algorithm. Avoid unsupported claims such as “private means only the owner” unless the permission/access implementation confirms that behavior.

### 2.3 Participation audience and `participants` visibility

The maintainer's clarification for Agora is that participation audience can be configured for:

| Participation audience | Meaning |
|---|---|
| `everyone` | Participation is open to the eligible audience. |
| `users` | Participation is limited to selected accounts. |
| `groups` | Participation is limited to selected Nextcloud groups. |
| `lottery` | Participation is limited to people selected through a lottery. |

The `participants` visibility mode follows the audience configured for participation. Consequently, when the participation audience is lottery-selected, `participants` visibility follows that selected audience too.

**Source boundary:** this relationship is the maintainer's domain clarification. The supplied `inquiry.types.ts`, `option.types.ts`, `votingType.ts` and `inquiryGroups.types.ts` excerpts do not contain a dedicated participation enum defining `everyone`, `users`, `groups` and `lottery`. Verify the actual participation type/configuration before treating this table as a complete code-level enum inventory. The value `none` exists for `VoteScope` and support-related configurations in the provided voting model; it should not be assumed to be a participation audience value.

### 2.4 Do not confuse visibility with permissions, sharing or filters

- **Visibility** describes the configured audience/scope for seeing an object.
- **Permission** (`view`, `edit`, `delete`, `support`, `comment`, etc.) describes what an account is allowed to do.
- **Sharing** is represented separately in inquiry current-user state (`isShared`, `shareToken`). It is not another `VisibilityType` value.
- **Filters** such as `private`, `group`, `shared`, `all` and `participated` identify list/filter modes; they are not visibility enum values.

The same word can therefore need different translations depending on whether it labels a visibility setting, a permission, a share action or a navigation filter.

## 3. Support and voting: distinct but related concepts

### 3.1 Support

`SupportData` in `votingType.ts` describes a recorded support-related contribution associated with an inquiry and optionally an option. It includes a user, value, timestamps and optional metadata such as reaction, weight, delegation, proof and comment.

In the user interface, **Support** is a broad expression or measure of a participant's position/response. It is not automatically the same as a formal vote. Depending on the configured mechanism, it may be binary, ternary, a reaction, a rating, a score or another supported interaction.

**Translation guidance:** do not translate *Support* as customer support, technical assistance or helpdesk. Do not automatically translate it as *Vote* either. Use the specific screen and mechanism to choose the closest natural term.

### 3.2 Support feature

The `SupportFeature` union in `votingType.ts` contains:

- `binary`
- `ternary`
- `reaction`
- `star`
- `score`
- `majority_judgment`
- `approval_delib`
- `none`

The source comments categorize these as informal support features for deliberation, with `none` meaning discussion without support features. Their user-facing descriptions/labels are defined in the engine registry, not by translating these identifiers.

### 3.3 Voting method / voting engine

The `ENGINE_DEFINITIONS` registry contains definitions for different mechanisms, including:

| Engine key | User-facing label in source | Translator meaning |
|---|---|---|
| `binary` | Yes / No | Binary response on an option. |
| `ternary` | For / Abstain / Against | Three-way response including abstention. |
| `star` | Star Rating | Rating on a star scale. |
| `score` | Score Voting | Numeric score for options. |
| `majority_judgment` | Majority Judgment | Graded evaluation; median grade determines the winner. |
| `approval` | Approval Voting | Select all options the voter approves. |
| `ranking` | Ranked Choice | Rank options by preference. |
| `borda` | Borda Count | Ranked preferences converted to points by position. |
| `condorcet` | Condorcet | Pairwise comparison method. |
| `approval_delib` | Simple Approval (Deliberative) | Simple approval response for deliberation. |
| `quadratic` | Quadratic Voting | Voting using a quadratic cost mechanism. |
| `token_weighted` | Token / Weighted | Votes or allocations weighted by tokens/weights. |
| `phased_voting` | Phased Voting | Multi-round voting with elimination. |
| `reaction` | Reactions | Emoji reactions expressing an opinion. |
| `none` | No Support | Discussion without support features. |

Use established target-language terms for recognized methods such as Condorcet, Borda Count, Approval Voting and Majority Judgment. Preserve a method's meaning; do not translate algorithm names as ordinary descriptive words if a recognized technical name exists.

### 3.4 Important type-model inconsistency for maintainers

The supplied code defines `VotingEngine = SupportFeature`, so the `VotingEngine` alias only includes the eight `SupportFeature` values. However, `ENGINE_DEFINITIONS` also contains keys such as `approval`, `ranking`, `borda`, `condorcet`, `quadratic`, `token_weighted` and `phased_voting`. `isValidSupportFeature()` checks all registry keys and declares the result as a `SupportFeature` type guard.

These declarations do not currently describe the same set of values. This is a TypeScript/domain-model consistency issue for maintainers to verify; translators should not try to resolve it by inventing or merging terminology. The `support.types.ts` file is also needed to understand the separate `SupportEngine` type imported by inquiry and inquiry-group definitions.

### 3.5 Vote, ballot and results

| Term | Meaning | Translation guidance |
|---|---|---|
| **Vote** | A formal voting action/selection submitted using a voting mechanism. | Keep distinct from a general expression of support or a reaction. |
| **Voter** | An account/person submitting a vote. | Use the target language's natural term for a person casting a vote. |
| **Ballot** | A submitted set of selections, rankings or allocations, where this term appears in the UI. | Do not confuse with the voting method or the final result. The supplied types use `SupportData`; they do not establish that *Ballot* is a visible UI label. |
| **Voting result** | Aggregated output from a method, such as totals, percentages, rankings, grade distributions, pairwise results, weights or winners. | Use a plural/collective term natural in the target language. Keep distinct from an individual vote. |
| **Quorum** | A required minimum level of participation or support for a decision/process. | Use the established legal/electoral term where appropriate; do not conflate with a majority. |
| **Delegation** | An advanced voting/support configuration related to delegated or proxy participation. | Preserve the technical meaning; do not translate as ordinary assignment of a task. |

## 4. Voting configuration vocabulary

The following type members are primarily implementation/configuration concepts. Translate user-facing labels and explanations, not raw enum keys when they appear as code or stored identifiers.

| Concept | Values/examples | Meaning |
|---|---|---|
| **Phase** / `InquiryMode` | `deliberative`, `voting`, `hybrid`, `filtration`, `progressive`, `liquid` | The configured mode/phase of an inquiry's decision process. `InquiryMode` aliases `Phase` in the supplied type. |
| **Vote scope** | `per_option`, `cross_option`, `flex`, `none` | Describes whether a mechanism applies separately to each option, across options, flexibly, or not at option level. |
| **Input model** | `scalar`, `selection`, `ranking`, `allocation`, `reaction`, `flex` | Describes the shape of the participant's input. It is not a UI layout. |
| **Option view mode** | `list`, `kanban`, `grid`, `checkbox`, `radio`, `dropdown`, `slider`, `emoji`, `ranking`, `matrix`, `calendar`, `map`, `gallery`, `timeline`, `cards`, `results` | Describes how options or voting interactions are presented. Keep distinct from the voting method. |
| **Option type** | `text`, `date`, `location`, `user`, `group`, `file`, `link`, `number`, `boolean`, `color`, `image` | Describes the kind/value of option content. Keep distinct from `OptionViewMode`. |
| **Voting configuration** | `supportFeature`, `votingEngine`, `phase`, `viewMode`, `optionType`, `options` | Groups the settings that determine the support/voting interaction and its presentation. |
| **Scale** | minimum, maximum, step, labels | Numeric range and increments for score/rating inputs. |
| **Grade** | predefined or custom evaluation level | A level used by grading methods such as Majority Judgment. |
| **Ranking** | ordered preference positions | An ordering of options, not a score scale. |
| **Approval** | selection of all options a voter approves | A selection method; distinguish from approval as a general feeling or administrative authorization. |
| **Allocation** | distribution of credits/points/weights | An input model where a voter distributes a limited resource. |
| **Quadratic cost** | cost that increases quadratically with allocated votes/credits | Preserve the mathematical mechanism in descriptions. |
| **Weighted voting** | votes/allocations carry different weights | Do not imply every participant has equal voting weight. |
| **Round** | one stage of a phased voting process | Distinguish from a repeated vote or a discussion round unless context confirms. |
| **Elimination rule** | `bottom`, `threshold`, `top` | Rule used to remove or retain options between rounds. |
| **Tie** | equal rank/result | Use the standard term for a tied result, not a knot. |

## 5. Status and lifecycle terminology

Agora has several status models. Avoid translating every occurrence of **Status** with one assumed meaning when the UI context can specify it.

| Object / property | Values in supplied types | Meaning |
|---|---|---|
| Inquiry moderation status | `draft`, `pending`, `accepted`, `rejected` | Moderation/review state. |
| Inquiry workflow status | `draft`, `waiting_approval`, `active`, `closed`, `rejected` | Inquiry's process/lifecycle state. |
| Publication status | `draft`, `pending`, `published`, `archived`, `deleted` | Publication/availability lifecycle. |
| Option status | `draft`, `published`, `archived`, `deleted`, plus extensible string values | Lifecycle of an individual option. |
| InquiryGroup workflow status | `draft`, `active`, `archived`, `closed`, `completed`, `suspended`, `canceled` | Lifecycle of a container/group. |
| Family status | `{ value, label, color }` | Configurable status label used by a family; not necessarily one of the fixed workflow enums above. |

**Translation guidance:** where possible, the source should say *Publication status*, *Moderation status*, *Inquiry status*, *Option status* or *Group status* instead of a context-free *Status*. The enum values themselves are identifiers; the user-facing labels should be translated through the application's translation mechanism.

## 6. Permissions and user state

The Inquiry, Option and InquiryGroup models each have separate permission shapes. Examples include `view`, `edit`, `delete`, `archive`, `support`, `comment`, `changeOwner`, and object-specific actions such as `addOptions`, `confirmOptions`, `addInquiries` or `reorderOptions`.

- **Permission** means an allowed action, not an audience or visibility mode.
- **Owner** is the account that owns/manages the object; do not automatically translate as creator if ownership can change.
- **Moderator** / **moderation** concerns review and handling of content; it is distinct from ownership and voting.
- **Participant** is a person/account taking part in an inquiry or process. It may be used as an audience concept as well as a role, so check context.
- **Current user status** contains per-user state such as whether the current account is involved, has supported, is logged in, is owner, and its role. These flags are not additional visibility modes.
- **Share token** is a technical token associated with sharing; do not translate the token value itself.

## 7. Discussion and contributions

| Term | Meaning | Translation guidance |
|---|---|---|
| **Comment** | A contribution/message associated with an inquiry or option. | Use the normal term for a comment or message; do not confuse with an Option. |
| **Debate** | A structured discussion around an inquiry or its options. | Distinguish from voting and from a single comment. |
| **Deliberation** | Consideration and exchange of views before or alongside a decision. | Prefer a term meaning thoughtful collective consideration, not simply a formal vote. |
| **Reaction** | A lightweight response, often represented by an emoji. | Distinguish from a formal vote and a written comment. |
| **Argument** | A reason or contribution in a discussion, if this term appears in a particular UI context. | Do not assume every Option is an argument. |

## 8. Translator decision rules

1. Check the full source phrase and screen context before translating a short or ambiguous word.
2. Check whether the string refers to an Inquiry, Option, InquiryGroup, OptionGroup, Nextcloud group, visibility setting, permission, filter or voting method.
3. Keep **Support** distinct from **Vote** unless the UI explicitly labels a formal voting action as a vote.
4. Keep **Visibility** distinct from **Participation**, **Permission** and **Sharing**.
5. Do not translate enum keys, property names, API identifiers or placeholders as prose.
6. Flag an ambiguous or inconsistent source string for the maintainer instead of guessing.

