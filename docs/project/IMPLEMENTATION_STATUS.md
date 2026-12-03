# Kumo 2.0 release ledger

| Requirement | Design | Source | Evidence / status |
|---|---|---|---|
| AUTH-001 | Sign in, registration and recovery | auth/, assets/backend/login.php | VERIFIED locally for native registration, delivery to TLS test mailbox, verification, login, recovery and prior-session invalidation. Staging deliverability and Google OAuth open. |
| ONB-001 | Setup and guided tour | Main/homepage.php, assets/JS/main.js | IN PROGRESS. Verified new-account setup entry, skip, university and professional setup submissions, generated class/responsibility and automatic tour. Full wizard interaction across all stages needs coverage. |
| CLOUD-001 | Manage Cloud | Main/manage_cloud.php, create_cloud.php | VERIFIED for root creation, rename, saved color, dependent-content protection, account isolation and confirmed empty deletion. |
| DASH-001, USER-001 | Home and Settings | Main/homepage.php, save_preferences.php | IN PROGRESS. Verified appearance at fresh login and retention after widget restore. Profile settings and comprehensive responsive review remain. |
| TASK-001 | Tasks and task details | Main/homepage.php, assets/backend/*task.php | VERIFIED locally for creation, edit, completion, filtering, reopening and deletion. |
| CAL-001 | [Calendar](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7?node-id=5-116) | Main/calendar.php | VERIFIED locally for deadline and exam visibility, cross-month periods, account isolation and source task navigation. |
| WIDGET-001 | Arrange Your Sky | assets/backend/save_widgets.php | VERIFIED locally for add, desktop drag, mobile move, size, failed-save retry, fresh login, user isolation and restore with preserved appearance. |
| NOTE-001 | Notebook | Main/note_editor.php, Main/homepage.php, assets/backend/save_note.php | VERIFIED locally for private create, edit, title search within Cloud, reopen and delete. The editor fallback was used in browser automation. |
| SHARE-01, SHARE-02, SHARE-03, SHARE-04 | [Owner, recipient and recovery frames](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7?node-id=1-2) | Main/shared_notes.php, note_editor.php, assets/backend/save_note.php | IMPLEMENTED. See [test evidence](../testing/QA_REPORT.md) for individual verified behaviors. |
| COLLAB-01, SPACE-01 | [Study document concept](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7?node-id=2-2) | No runtime implementation | NOT STARTED |
| PUB-01 | [Publication preview concept](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7?node-id=2-14) | No runtime implementation | NOT STARTED |
| PROFILE-01 | [Moderation concept](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7?node-id=2-25) | No runtime implementation | NOT STARTED |

## Deployment and QA handoff

Use PHP 8.2+ with mysqli/mysqlnd and DOM, and MariaDB with InnoDB. For a clean local install select an empty database, import `assets/database/schema.sql`, configure the database per the project README and use the normal registration/verification route. For an existing installation apply the applicable task and widget migrations and the new note sharing migration. The current upgrade scripts preserve email verification state. Accounts predating verification need to confirm their address using the resend flow. Review legacy account and schedule structures before running the corresponding scripts.

Commit 67e57e7 removed the tracked asset case collisions and retained all active asset paths. A target-host smoke test remains necessary. Figma now contains 15 core-flow wireframes at three widths as well as the collaboration concepts. Visual parity, expanded component states, design approval and staging acceptance remain outstanding.
