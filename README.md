# Agora 1.8.0

[![Dependabot status](https://img.shields.io/badge/Dependabot-enabled-brightgreen.svg?longCache=true&style=flat-square&logo=dependabot)](https://dependabot.com/) [![Software License](https://img.shields.io/badge/license-AGPL-brightgreen.svg?style=flat-square)](file:///home/vini/Nextcloud/agora1.8.0/COPYING) [![REUSE status](https://api.reuse.software/badge/github.com/vinimoz/agora)](https://api.reuse.software/info/github.com/vinimoz/agora)


**Agora is an open-source participatory and direct democracy platform for Nextcloud**, inspired by [Decidim](https://decidim.org/) and built on the Nextcloud ecosystem.

It enables communities, organizations, institutions, municipalities and citizen groups to organize proposals, debates, consultations, petitions, projects, deliberations and collective decision-making processes.

Agora provides flexible participation models, advanced voting methods, structured discussions and configurable democratic processes, while keeping data under the control of your Nextcloud server.


## 🚀 What's New in 1.8.0

Agora 1.8.0 introduces a major evolution of the platform, combining a redesigned user experience with a more flexible architecture for democratic participation and decision-making.

### 🔐 New Visibility & Participation Architecture

Agora introduces a clear separation between **Visibility**, **Participation** and **Sharing**.

These are independent concepts with different responsibilities.

**Visibility — Who can see an inquiry?**

Visibility determines which Nextcloud users can access and discover an inquiry.

Available visibility levels include:

- 🔒 Private — Restricted access.

- 👥 Groups — Restricted to selected Nextcloud groups.

- 👤 Users — Restricted to selected Nextcloud users.

- 🌍 Everyone — Available to all users of the Nextcloud instance.

Visibility concerns inquiry access and is independent of Nextcloud's sharing functionality.

**Participation — Who can participate in an option?**

Participation settings apply to options and determine who is eligible to participate in a particular participation or voting process.

Available participation modes include:

- 🚫 None — No participation allowed.

- 🌍 Everyone — Open participation.

- 👥 Groups — Participation restricted to selected groups.

- 👤 Users — Participation restricted to selected users.

- 🎲 Lottery — Participants selected through a lottery-based process.

This separation makes it possible to create inquiries accessible to a broad audience while restricting participation in individual options to specific groups or selected participants.

**Sharing — Independent Nextcloud functionality**

Nextcloud sharing remains independent of the Visibility and Participation models.

It provides its own mechanisms for sharing content and managing access, without being part of the new Visibility configuration.

### 🎲 Lottery-Based Participation

Agora introduces lottery-based participant selection for options.

This allows participation processes to select participants through a lottery rather than relying exclusively on open participation or predefined groups.

Possible applications include:

- Citizen assemblies.

- Citizen juries.

- Deliberative panels.

- Representative consultations.

- Restricted working groups.

- Collective decision-making processes.

Lottery-based participation provides a foundation for organizing more structured and representative democratic processes.

### 🏛 New Agora Experience & Redesigned UX

Version 1.8 introduces a redesigned landing page and navigation system, creating a more intuitive way to discover, organize and participate in democratic activities.

The new landing page integrates organizational templates and configurable navigation to adapt the experience to different contexts.

Other improvements include:

- Dynamic redesigned family-based navigation.

- Improved inquiry group organization.

- Nested group navigation.

- Improved inquiry creation and editing.

- More consistent cards, lists and detail views.

- Better integration with the Nextcloud design system.

- Improved separation between participation and management experiences.

The goal is to make Agora accessible for everyday community participation while supporting more complex institutional democratic processes.

### 🗳 Advanced Voting on Inquiries & Options

Agora 1.8 extends its unified Support & Voting Engine architecture.

Voting is no longer limited to individual options: **complex voting processes can now also be organized directly on inquiries.**

This provides two complementary approaches:

- **Option-level voting** — Participants vote on individual options.

- **Inquiry-level voting** — Participants take part in a voting process directly associated with an inquiry, including more complex decision-making methods.

This makes it possible to organize both simple consultations and more advanced collective decisions.

**Deliberative support mechanisms:**

- 👍 Binary support (Yes / No).

- ⚖️ Ternary support (For / Abstain / Against).

- ⭐ Star rating.

- 🔢 Score voting.

- 🧠 Majority Judgment.

- ✅ Approval support.

- ❤️ Reactions.

- 🔥 Trending participation.

- 💬 Discussion-only mode.

**Advanced voting methods:**

- 🏆 Condorcet methods:

  - Schulze.

  - Copeland.

  - Minimax.

  - Ranked Pairs.

  - Kemeny-Young.

- 📊 Borda Count.

- 🧠 Majority Judgment.

- ✅ Approval Voting.

- 📝 Ranked Choice Voting.

- ⚡ Quadratic Voting.

- ⚖️ Token / Weighted Voting.

- 🔄 Phased Voting.

The unified architecture provides configurable voting engines, participation models and presentation layouts for different democratic processes.

### 🧩 Flexible Democratic Structures

Agora provides a flexible architecture for organizing democratic activities through:

- Workspaces.

- Inquiry groups and nested groups.

- Inquiries and proposals.

- Options and responses.

- Comments and structured discussions.

- Configurable families and inquiry types.

This architecture supports different organizational structures, from small community initiatives to municipalities and larger institutions.


## ⚠️ Important Upgrade Notice

Agora 1.8 introduces significant changes to participation, visibility configuration, voting and the user interface.

Before upgrading:

1. Perform a complete Nextcloud backup.

2. Back up your database.

3. Back up your Agora application data.

4. Test the upgrade in a staging environment whenever possible.

Administrators should verify their existing inquiry configurations, visibility and participation settings, voting engines and custom templates after upgrading.

**A verified backup is strongly recommended before any production upgrade.**


## ✨ Key Features

### Democratic Participation

- Independent visibility and participation configuration.

- Lottery-based participant selection for options.

- Proposals, consultations, petitions and projects.

- Comments and structured discussions.

- Flexible deliberative participation mechanisms.

- Citizen assemblies and collective decision-making.

### Voting & Decision-Making

- Binary and ternary support.

- Star ratings and score voting.

- Majority Judgment.

- Approval Voting.

- Condorcet voting methods.

- Borda Count.

- Ranked Choice Voting.

- Quadratic Voting.

- Weighted and token-based voting.

- Phased voting.

- Complex voting directly on inquiries.

- Option-level voting.

### Organization & Management

- Custom inquiry families and types.

- Nested inquiry groups.

- Configurable workspaces.

- Categorization and filtering by family or location.

- Configurable organizational templates.

- Moderation and publication management.

- Flexible inquiry and option structures.

### Nextcloud Integration

- Privacy-first architecture: data remains on your Nextcloud server.

- Integration with Nextcloud Forms, Polls, Deck and Collectives.

- Nextcloud groups and user management.

- Nextcloud sharing integration.



## 🧰 Templates

Agora provides configurable templates to help administrators quickly create democratic spaces adapted to different organizational contexts.

Templates can define:

- Organization types.

- Inquiry families and types.

- Participation configurations.

- Support and voting engines.

- Inquiry group structures.

- Available tools and presentation layouts.

- Landing page configuration.

Typical use cases include:

- Municipalities and local democracy.

- Universities and educational institutions.

- Companies and internal governance.

- Associations and community organizations.

- Citizen participation initiatives.

📄 **Instructions:** `agora-template-instructions.md`

🧪 **Example:** `agora-template-instructions.json`

🙏 **Thanks to contributor:** [LexioJ](https://github.com/LexioJ)


## 📥 Installation / Update

### Requirements

- Nextcloud 31+

- PHP 8.1+

### Install Latest Release

Install directly from the [Nextcloud App Store](https://apps.nextcloud.com/apps/agora).



### From Git

```
git clone https://github.com/vinimoz/agora.git    
cd agora    
make setup-dev      \\\# Dev environment    
make setup-build    \\\# Runtime environment    
npm run build       \\\# Compile JS    
make appstore       \\\# Full build    
occ app:enable agora
```

## 🖼️ Screenshots

| Family | Creation | Edit Inquiry | Edit Group | Group view | Group view 2 | Inquiry Type | Grid View | List View | Option Debate | Option Tree | Template |
| :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: |
| ![Family](screenshots/Family.png) | ![Creation](screenshots/Creation.png) | ![Edit Inquiry](screenshots/EditInquiry.png) | ![Edit Group](screenshots/EditGroup.png) | ![Group view](screenshots/GroupView.png) | ![Group view](screenshots/GroupView2.png) | ![Inquiry Type](screenshots/SettingInquiryType.png) | ![Grid](screenshots/Grid.png) | ![List](screenshots/ListView.png) | ![Settings](screenshots/OptionDebate.png) | ![Settings Inquiry](screenshots/OptionTree.png) | ![Template](screenshots/Template.png) |


## 📚 Documentation

| Document | Description | Link |
| :-: | :-: | :-: |
| **👤 User Guide** | Complete user manual with step-by-step instructions | [📖 USER\_GUIDE.md](file:///home/vini/Nextcloud/agora1.8.0/docs/USER_GUIDE.md) |
| **👤 Admin Guide** | Admin manual with step-by-step instructions for template and customization | [📖 ADMIN\_GUIDE.md](file:///home/vini/Nextcloud/agora1.8.0/docs/ADMIN_GUIDE.md) |
| **🔧 Template Guide** | Template configuration for administrators | [📘 template\_guide.md](file:///home/vini/Nextcloud/agora1.8.0/docs/template_guide.md) |
| **🔌 API Guide** | REST API documentation for developers | [🔌 API\_v1.0.md](file:///home/vini/Nextcloud/agora1.8.0/docs/API_v1.0.md) |
| **📋 Template Schema** | JSON schema for template validation | [📋 Agora-template-schema.json](file:///home/vini/Nextcloud/agora1.8.0/docs/Agora-template-schema.json) |
| **🏛  Democratic Guide** | Democratic voting guide | 🏛 [ Democratic\_vote](file:///home/vini/Nextcloud/agora1.8.0/docs/Democratic_vote.md) |


## 🗺️ Roadmap

### 1.9 — Process & Workflow 🔄

- Configurable processes and phases.

- Automated transitions and rules.

- Workflow-based inquiry management.

- Advanced deliberation and decision-making processes.

### 2.0 — Rights & Permissions 🔐

- More granular access control.

- Advanced roles and responsibilities.

- Extended delegation and governance mechanisms.


## 📄 License

This project is licensed under the GNU Affero General Public License v3.0 — see the [COPYING](file:///home/vini/Nextcloud/agora1.8.0/COPYING) file for details.

## 🙏 Credits

Developed by ViniMoz

Icons by Material Design Icons

Thanks to all contributors and community members helping shape participatory democracy on Nextcloud.

## 🛠 Support

- Report bugs or request features: [GitHub Issues](https://github.com/vinimoz/agora/issues)

- Community support: [Nextcloud Help](https://help.vinimoz.com/c/apps/agora/)

## 🤝 Contribution

Please read our [Code of Conduct](https://vinimoz.com/community/code-of-conduct/) to ensure collaboration in a positive and respectful way.

All contributions are welcome! Whether you're fixing bugs, improving documentation, or adding new features, we appreciate your help in making participatory democracy more accessible.

