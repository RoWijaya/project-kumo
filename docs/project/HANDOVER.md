# Release candidate handover

| Deliverable | Location | State |
|---|---|---|
| Product vision, proposed audiences, stories, journeys, goals and release scope | [Core PRD](../product/PRD.md) and [collaboration specification](../product/COLLABORATION.md) | Written. Persona assumptions and adoption metrics need user research. |
| Inventory, roadmap, traceability and outstanding decisions | [Release ledger](IMPLEMENTATION_STATUS.md), [audit](INITIAL_AUDIT.md), [changelog](CHANGELOG.md) | Updated against the local build. |
| Figma design and responsive layouts | [Figma file](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7), [design guidance](../design/WORKSPACE.md) | Editable draft: 15 core flow wireframes at three sizes, six collaboration views, reusable controls and light/dark variables. Production design approval and full states still open. |
| Architecture, data and API contracts | [System and database map](../architecture/SYSTEM_OVERVIEW.md), [note authorization ADR](../architecture/NOTE_ACCESS.md), [workspace routes](../api/PERSONAL_WORKSPACE.md), [schema](../../assets/database/schema.sql) | Core workspace and sharing documented. Provider-specific OAuth validation and a complete reference for optional administrative routes remain open. |
| Development and deployment | [Environment and release procedure](../development/SETUP_AND_RELEASE.md), [sample config](../../assets/backend/config.local.example.php) | Local runs exercised. Hosting-specific deployment, backup/restore and mail delivery still need staging access. |
| QA, regression evidence and screenshots | [Report](../testing/QA_REPORT.md), [test harness](../../tests/run_sharing.py), [migration rehearsal](../../tests/legacy_notes.py) | Local evidence only. Independent screen-reader testing, cross-browser coverage and production-like load testing remain open. |

## Release decisions

Core release work centers on private Clouds, calendar navigation, notes, tasks and dashboard customization. The calendar projects dates from existing records. Cloud deletion is limited to an empty workspace. Existing installations must apply the sharing migration before deploying the updated editor. Accounts without recorded email verification need a working resend/verification path.

The Weather helper stores a city preference; there is no forecast provider. Live synchronization, workspace membership and public publishing are staged in the collaboration specification. Invite-only shared notes currently use read or edit access and revision checks. Stage 1 tests establish stale-save recovery, not concurrent document merging.

For rollout, start with a backed-up staging copy, check migrations against actual historical schemas, confirm email/OAuth configuration and obtain visual approval. Release ownership, production monitoring and rollback rehearsal need the target environment.
