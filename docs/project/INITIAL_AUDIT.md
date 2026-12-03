# Kumo 2.0 discovery · 3 December 2026

The working branch is `codex/kumo-2-product`. The starting checkout contained uncommitted dashboard, editor, authentication and migration work. Git tracks 19 path pairs differing only by case. A Windows checkout cannot represent both versions independently. Reconcile this on a case-sensitive checkout before shipping to Linux.

| Area | Observed behavior and evidence | Release implication |
|---|---|---|
| Identity | `auth.php` checks session user, verification, role and auth version. Remember tokens may restore the session. | Sharing must use the authenticated ID on every read and write. |
| Personal workspace | `homepage.php` resolves Clouds by account and renders child Clouds, tasks, academic terms and recent notes. | Membership in one note grants no Cloud access. |
| Editing | Quill posts sanitized HTML to `save_note.php`. Inserts require a submission token. Existing saves overwrite by owner, Cloud and note. | Introduce a revision precondition before enabling a second writer. |
| Schema | Fresh-install notes lack the title field the editor selects and have a unique owner/Cloud index. Task priority fields and widget instances live in separate migrations. | Fresh-install smoke tests must perform real writes and open the dashboard. |
| Onboarding | The dashboard consults browser-wide flags in addition to account setup/tour state. | Another person's completed onboarding can suppress first use on a shared computer. |
| Community | Sidebar has a coming-soon action. The schema has no publication, membership or report entities. | Start with explicit invitations to individual existing notes. |
| Operations | PHP, mysqli, MariaDB and Apache serve the application. Quill and its resize module load from external CDNs. | Exercise failed dependency loads before release. |

Runtime evidence and release status belong in the QA report. Source presence alone establishes implementation only.
