# Stage 1 sharing QA · 3 December 2026

## Personal workspace and authentication regression

| Case | Expected and actual result |
|---|---|
| New account and recovery under /Kumo | PASS. A new user registered in Chrome, received local TLS mail, was refused before verification, confirmed the delivered link, signed in and reached setup. Password reset invalidated the previous session and the new password worked. |
| Academic setup | PASS. Submitting university setup created the chosen class, and reloading automatically displayed the tour. |
| Private workspace | PASS. Created a Cloud, renamed it and selected a color. Home rendered the saved color. Another account could not open its management page. Presence of a note prevented deletion. Explicit deletion succeeded once empty. |
| Notes | PASS. Created and edited a note, searched the new title, reopened the original content and deleted it through the editor. |
| Tasks | PASS. Created a due task, edited its title, completed it, found it in the completed list, reopened and deleted it. The first regression run caught a pointer interception on Save; the revised task row passed the same click. |
| Calendar | PASS. Chrome opened a task from its December entry, showed a December–January exam in both months, omitted the December deadline in January, and excluded the owner's dates for a second account. Captured at 1280, 768 and 390 pixels with no horizontal overflow. |
| Widgets | PASS. Added Clock and Tasks, dragged on desktop, moved on mobile, changed size, retried a simulated failed save with draft intact, and verified order/size after a separate login. Restore preserved the saved dark theme. |
| Legacy notes | PASS on a synthetic legacy schema with the former unique owner/Cloud constraint. Two migration runs preserved note ID, owner, Cloud, HTML and timestamp. The note remained private and a second note could be inserted. A production-like backup rehearsal remains open. |

Run the [documented local suites](../development/SETUP_AND_RELEASE.md). Screenshots and results use disposable fixtures. Actual provider delivery and production rollout require separate evidence.

Actual rendered calendar: [desktop](screenshots/calendar-1280.png) and [mobile](screenshots/calendar-390.png). Both account upgrade scripts also passed a pending-account regression: importing them into the test schema left email_verified_at unset.

All three browser suites passed from a clean local Git clone. The final mobile task interaction was also rerun from that clone after the completion form began posting the desired state explicitly. Professional setup generated the requested responsibility, and a saved display name appeared after a separate login. The PHP unit checks passed for empty notes, Unicode formatting, unsupported wrappers and CSRF validation. The static path check matched 90 literal asset URLs across 12 entry pages to case-sensitive Git paths.

### Local volume baseline

Test account with 101 Clouds, 2,000 tasks and 1,002 notes. One warm-up followed by 20 sequential loopback requests per route on PHP's development server, measuring complete HTML response receipt. Home measured 142 ms median and 174 ms p95 (79,009 bytes). The December agenda measured 37 ms median and 66 ms p95 (32,445 bytes). These figures exclude browser paint, concurrent requests, TLS to a public host and external assets. Repeat on staging before setting a performance budget.

Environment: local PHP 8.2.12, disposable MariaDB database, Chrome controlled by Playwright. Two verified fixture accounts sign in with the application's login endpoint using separate cookie jars. The harness creates a new schema and drops only that schema afterward. No production credentials or personal records are required.

| Case | Expected | Observed result |
|---|---|---|
| Private note and sibling isolation | Nonmember reads return 404, including when another note in the same Cloud is shared. | PASS. Both requests returned 404. |
| Owner invitations | Create invitation from editor, then recipient sees its metadata but cannot read the note. | PASS. Inbox showed pending and direct editor access returned 404. |
| Decline, reinvite, accept | Declining removes the action. A new invitation can be accepted. | PASS. Recipient opened the original paragraph after accepting. |
| Viewer and management permissions | Viewer has no save control. A save cannot change content. Manage screen is owner-only. | PASS. Save returned 409 and manage returned 404. |
| Promote and save | Changing permission to editor allows a current-revision update. | PASS. Save redirected to the editor and the new text was readable. |
| Concurrent stale writer | Reject second submission based on old revision. Keep its draft recoverable. | PASS. HTTP 409 contained the submitted draft. The stored note still held the first writer's paragraph. |
| Revoke | Already signed-in collaborator loses new reads and writes immediately. | PASS. Editor returned 404 and the subsequent save returned 409. |
| First use on a shared browser | Old browser-wide flags must not conceal the account's setup or guided tour. | PASS. With both flags set, the new verified fixture displayed setup. Skip opened the guided tour. Close returned HTTP 200 and the reloaded account stayed out of setup. Registration and email delivery were outside this test. |
| Editor dependency fallback | An accepted editor can type and save when remote scripts fail. | PASS. Playwright filled the editable content and clicked Save note. The redirect included saved=1 and the next read contained the change. |
| Desktop and mobile sharing | Owner can manage grants on desktop. A recipient can find and open the accepted note at 390 pixels. | PASS for the two captured fixture views. The inbox fit the viewport and the note opened. |
| Repeat migration | A fresh database accepts the sharing migration twice. | PASS on the disposable MariaDB instance before browser execution. |

Run `python tests/run_sharing.py` from the repository with `KUMO_TEST_PORT` set to the port of an isolated loopback MariaDB instance with its disposable local root login. Set `NODE_PATH` to the directory containing Playwright if it is installed outside the project. The harness uses installed Chrome and XAMPP binaries; override `KUMO_TEST_PHP` and `KUMO_TEST_MYSQL` for other installations. Set `KUMO_TEST_SCREENSHOTS` to an existing output directory to capture desktop owner and mobile recipient screens.

External editor CDNs are deliberately unavailable in this suite. Mail delivery, production configuration, live simultaneous editing, shared Clouds, moderation and public discovery have no passing result here. Stage acceptance still needs accessibility review, design approval and a migration rehearsal on a backed-up representative legacy database.
