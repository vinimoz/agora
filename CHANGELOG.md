# Changelog
All notable changes to this project will be documented in this file.

# [1.7.17] - 2026-12-04
- Add: translation helper and script
- Bug #89: fix(l10n): Spell product and proper names correctly
- Bug #88: fix(l10n): Fix spelling in user-facing strings
- Bug #84: fix(inquiry): close and reopen inquiries again
- Bug #85: fix(migration): delete orphan rows before adding foreign keys


# [1.7.16] - 2026-10-28
- Bug #81: Php memory error during upgrade

# [1.7.15] - 2026-10-22
- Bug #80: list the user's own comments under a vote card
- Bug #79: sign the code of the appstore package
- Bug #78: show full location and category names in their menus
- Bug #77: show the median and grade split on majority judgment cards
- Bug #76: keep one block per engine once the engines are closed
- Bug #75: show the not found page instead of the error trace
- Bug #74: refuse votes once the inquiry has expired
- Bug #73: store the editor type of an inquiry type as a string
- Bug #72: apply showResults to aggregated results
- Bug #71: fix links to documentation pages
- Bug #70: filter regular inquiry lists for administrators
- Bug #68: answer 404 or 403 instead of 500
- Bug #67: drop others' votes instead of blanking them
- Bug: Fix access to options take same rights as inquiry parent
- Bug: Fix Not delete families who contains types 

# [1.7.14] - 2026-10-07
- Bug: Set comment, support feature from template
- Bug: Status already is remplaced when the inquiry is accepted.
- Bug: When the user is moderator 
- Bug: Fix the rights about share when access = groups

# [1.7.13] - 2026-09-24
Fix:
- Bug #66: keep others' votes hidden on engines closed to results
- Bug #65: pass family and access to InquiryDto again
- Bug #64: do not touch the description editor once destroyed
- Bug #63: check permissions on votes and support engines
- Bug #62: show voters only what they need to vote
- Bug #61: hide engine results until close, on stacked engine blocks
- Bug #60: hide an engine's results until it is close
- Bug #59: save stacked yes/no and grade answers automatically
- Bug #58: show overall progress below stacked engine blocks
- Bug #57: show one block per engine when an inquiry is split into themes
- Bug #56: fit the card grid to narrow screens
- Bug #55: open the comment field on chosen majority judgment grades
- Bug #54: comment on an option from its vote card
- Bug #53: grade a majority judgment option with one tap
- Bug #52: label the balance bar with position counts
- Bug #51: restrict editing and moderation to the users entitled to them
- Bug #50: fall back to the stored catalogue for option type labels
- Bug #49: answer 400 on a bad submit action and stop a PHP warning
- Bug #48: show every inquiry, and keep the list inside its area 
- Bug #47: publish results that match the ballots
- Bug #46: elect the best median, and show what was cast
- Bug #45: make the ballot usable again
- Bug #44: Bug in template creation
- Fix group inquiry owner display

Features: 
- Implemented group restricted view, formal and informal group creation.
- Add family/type for option and inquiry group modification in admin center.


# [1.7.12] - 2026-09-20
Fix:
- Bug #43: make commenting work on the /page/inquiry route
- Bug #42: show options not handled by any section
- Bug #41: translate leftover English strings
- Bug #40: allow creating an option with a title only
- In reel, cannot click on support
- Display Item, when there is an expieration date, support hidded.

# [1.7.11] - 2026-09-18
Fix:
- Bug #39 : pass family to InquiryDto on update

# [1.7.10] - 2026-09-17
Fix:
- Nextcloud 35 integration

# [1.7.9] - 2026-09-15
Fix:
- Bug #38: delete instead of DELETE
- Navigation
Feature:
- First IA integration
- New reel view

# [1.7.8] - 2026-08-16
Fix: 
- Navigation display ui
- Navigation menu creation
- I18n : plural

# [1.7.7] - 2026-08-07
Fix: 
- Deletion redirect of an inquiry
- Deletion an option
- Debate creation
- Navigation Ux at inquiry creation

Improvement:
- Debate UI
- Consensus UI
- Template.  
    
# [1.7.6] - 2026-07-17
Nc34 support and fix i18n

# [1.7.5] - 2026-06-28
New vote/support feature: Majority judgement, Condorcet, score, etc.

# [1.7.3] - 2026-06-8
Fix: TableManager: createSchemaManager and fix bug binary for support in migration from allow_support to support_feature.

# [1.7.2] - 2026-06-8
Fix: https://github.com/vinimoz/agora/issues/23

# [1.7.1] - 2026-04-20
New Features:
- Options add to vote, Kanban, Timeline from other options family.
- Actions are now displayed, with NcActions.
- New vote family option of inquiry and template for ( vote, tree, paired, Cards .. ) ( beta state  )

Fix:
- Create/View switch
- First attempt to fix Install/upate process rebuild. 1 - Polls index issues; 2 - Postgresql foreign keys...; 3 -  Json ui, rules, features, format
- Remove and adjust info.xml
- Dashboard css file.
- indexindex page change to page.index


# [1.7.0] - 2026-03-05
New Features:
- Templates loading.
- Options of inquiry and template for ( tree, paired, Cards .. )

Fix:
- Public share
- Dashboard display
- Count supports

# [1.6.1] - 2025-12-22
- Fix: Table for POSTGRES; Editing inquiry group ( refresh )

# [1.6.0] - 2025-12-22
- Fix: Update and forms in link form.
- Features: Add ternary support choice
- Collective group management


# [1.5.5] - 2025-11-15
- Fix: Administration type management popup fixed.
- Fix: Misc settings type users not handled properly
- Fix: run lint.

# [1.5.4] - 2025-11-14
- All resources implemented.
- Need to be fixed : upate side bar. Forms creation

- Fix: SideBar rights
# [1.5.3] - 2025-11-10
- First implementation of Resources, with integrating SibeBarAttachment.
- Features: Address fetch to link with Location
- Fix: SideBar rights


# [1.5.2] - 2025-11-09
- Fix: Variable name thanks to contributor

# [1.5.1] - 2025-11-04
- Add Misc fields features 
- FIX support hashes when upgrading

# [1.5.0] - 2025-10-31
- FIX unused settings
- FIX info.xml

# [1.5.0-rc2] - 2025-10-31
- FIX permissions rights
- FIX archiving

# [1.5.0-rc1] - 2025-10-27
- UPDATE: New database architecture
- IMPROVEMENT:
    - CoverId : Let u put an image for inquiry
    - Moderation status :
    - Possibility to create inquiries types and families types.
    - New UX design.
 

# [1.1.0] - 2025-10-02
- UPDATE: Most of Nc style have been used ( NcButton, NcSelect,..)
- FIX: insert image now working in tiptap,.
- FIX: IA in tiptap, has been change to use the Nextcloud IA ( not finalized yet )
- IMPROVEMENT: updated search bar.


# [1.0.0] - 2025-10-02
- FIX CSRF
- FIX Attachment issues, sharing now only files.
- FIX icons and screenshoot

# [1.0.0-rc5] - 2025-09-06
- Fix UI bugs in edit and display
- Add first language EN and DE ( not finalized )
- Private childs inquiries are displayed.

# [1.0.0-rc4] - 2025-09-06

- Uptate screenshoot
- Fix support implementation.
- Permissions update,
- Package update
- User Manual in doc directory

# [1.0.0rc3] - 2025-09-03

- Fix logo
- Debate
- Permissions update, need to be finalized

# [1.0.0rc2] - 2025-08-29

Several bug fix

# [1.0.0rc1] - 2025-08-15

First Draft
