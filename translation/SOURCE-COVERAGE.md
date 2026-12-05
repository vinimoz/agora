# Translation terminology review — source coverage

| Source | Status | What it establishes |
|---|---|---|
| `src/Types/inquiry.types.ts` | Supplied and reviewed | Inquiry, visibility, inquiry configuration, statuses, permissions, inquiry type/family, filters, unified Item |
| `src/Types/votingType.ts` | Supplied and reviewed | SupportFeature, VotingEngine alias, engine registry, voting configuration, input/view models, phases, support data and result shapes |
| `src/Types/option.types.ts` | Supplied and reviewed | Option, option configuration/visibility, status, permissions, option type/family and OptionGroup |
| `src/Types/inquiryGroups.types.ts` | Supplied and reviewed | InquiryGroup visibility/configuration/status/permissions, group type and UI configuration |
| `src/Types/support.types.ts` | Not supplied | Imported `SupportEngine` and `SupportResult` definitions remain to be checked |
| `src/Types/user.types.ts` | Not supplied | User/account/role type details remain to be checked |
| Participation-specific type | Not identified in supplied excerpts | `everyone`, `users`, `groups`, `lottery` are documented from maintainer clarification, not verified as an enum here |

This table records only the files supplied in the conversation. It is not a statement that the other files do not exist in the repository.
