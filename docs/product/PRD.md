# Kumo 2.0 release requirements

Kumo gives students, professionals and personal users a private home for related notes, tasks and dates. A Cloud is the unit of organization. Sharing starts with a deliberate invitation from a saved note. See the [collaboration specification](COLLABORATION.md) for requirements SHARE-01 through PROFILE-01 and the [audit](../project/INITIAL_AUDIT.md) for current capabilities. The October [product document](../PRD.md) records prior design intent.

## Audience and problem

These are design hypotheses pending interviews. A student preparing for finals needs notes and deadlines grouped by class. A professional preparing for a meeting needs the latest brief and outstanding actions. A personal user organizing a project needs quick capture and a small home dashboard. Fragmented tools may make each workflow harder. Validate by observing unaided completion and documenting where participants leave the flow.

## Essential journeys and release checks

| ID | User goal, entry and workflow | Acceptance including failure behavior |
|---|---|---|
| AUTH-001 | As a newcomer I register, verify my email, then sign in. As a returning user I can reset a forgotten password. | An unverified account stays restricted. Expired links can be replaced. Test logout, session invalidation and delivery in staging. |
| ONB-001 | As a new user I select a stage or skip setup, then take or dismiss the tour. | Setup and tour completion follow the account across devices. A different new user on the same browser sees setup. Failed setup saves can be retried. |
| CLOUD-001 | As a student I create a term and subject; as a professional I create a project and open it from Home. | Creation under a parent requires ownership and a valid name. Renaming and deletion require explicit scope and a preview of affected descendants before shipping. |
| DASH-001 | As a returning user I open Home, find My Clouds, then open one workspace. | Empty accounts get a creation action. Saved visibility and first-section order survive login. Navigation works with keyboard and narrow screens. |
| WIDGET-001 | As a user I open Arrange Your Sky, choose and order widgets, select size, save and reopen. | Restore defaults clears optional widgets only. Invalid changes leave the prior layout intact. Retry keeps unsaved choices. Weather and calendar labels describe available data. |
| NOTE-001 | As an author I open a Cloud, create, title, edit, search and delete a note. | Reload restores saved content and title. Explicit deletion affects one owned note. Concurrent changes preserve the newer version and offer draft recovery. |
| TASK-001 | As a user I add a task in a Cloud, set a due date and priority, filter, complete, reopen or delete it. | Edits persist after login. Invalid dates or priorities show a recoverable error. Overdue incomplete items can be distinguished from completed work. |
| CAL-001 | As a student I navigate dates and open the matching exam or assignment. | Term boundaries and deadlines agree with their source records. An empty period shows an empty state. Test period transitions and local date boundaries. |
| USER-001 | As a user I edit profile, appearance or dashboard preferences from Settings. | Reload and a second device reflect saved choices. An invalid setting or expired session preserves existing preferences. |

## Release scope and dependencies

First establish repeatable fresh installation, account setup, Cloud navigation, personal notes and tasks. The core release adds reliable customization, calendar navigation and Stage 1 note sharing. Live editing, shared workspaces and publication are subsequent releases. Anonymous edit links, popularity scoring and public access to personal Clouds are outside the core release.

Use native PHP sessions, ownership-scoped queries and server validation for each mutation. Support keyboard focus, labeled inputs, reduced motion, both themes and mobile reflow. Exercise network failures, concurrent saves and account isolation on a disposable database. Measure dashboard response time with representative note, task and Cloud counts before choosing a performance budget. Record the schema version, device, viewport and test dataset with results.

## Measures and decision gates

Record completed attempts over total attempts for registration, onboarding, note save, task create and layout restore. Count stale-save recoveries and unexpected losses separately. Require all critical release cases to pass on a clean installation and a migrated copy. Production mail, OAuth credentials, external editor scripts, Figma review and cross-platform path consistency are release dependencies. See the [implementation status](../project/IMPLEMENTATION_STATUS.md) for remaining verification.
