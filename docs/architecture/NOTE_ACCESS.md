# ADR · Authorize the note independently of its Cloud

**Adopted for Stage 1.** Kumo's note and Cloud each have an owner. The original editor admitted only Cloud owners. Granting a collaborator Cloud membership would reveal unrelated materials. A second copy of the note would diverge from the owner's document.

Keep one note. Add one invitation row per note and recipient, with a distinct invitation ID and nullable acceptance timestamp. Declining or revoking deletes the row. Reinviting creates a new ID so an old acceptance form cannot accept a replacement invitation.

| Entry point | Contract |
|---|---|
| GET `Main/shared_notes.php` | Authenticated recipient's invitations and accepted notes. Pending invitations show title, inviter and permission. |
| GET `Main/shared_notes.php?manage=N` | Owner configuration for a saved note. Returns 404 for an unavailable note. |
| POST to manage URL | Session CSRF token and action. Invite takes username and permission. Change takes share ID and permission. Revoke takes share ID. Role changes preserve pending/accepted state. Success redirects with HTTP 303. |
| POST to inbox | Accept or decline the pending share ID belonging to the authenticated recipient. The browser returns to the inbox. |
| GET `Main/note_editor.php?note_id=N` | Owner or accepted recipient only. A viewer gets sanitized content. A recipient has a return link to Shared notes. |
| POST `assets/backend/save_note.php` | An existing note needs its ID, Cloud ID, loaded revision, CSRF token, title and HTML. A single SQL update checks role, current grant, scope and revision while incrementing the revision. Zero affected rows returns 409 with the submitted draft. New notes retain the existing Cloud ownership and submission-token checks. |

Apply `assets/database/note_sharing_upgrade.sql` **before deploying PHP** to an existing MariaDB installation. Back up first. New installations get the same fields from `schema.sql`. The migration preserves IDs and contents, supplies a title for legacy notes, and replaces the known single-note constraint with a nonunique owner/Cloud index. Review installations with custom indexes separately. Old open editor tabs lack revisions and receive draft recovery on save.

### Later stages

Stage 2 requires authenticated document subscriptions, permission checks when subscribing and submitting updates, forced disconnect on revocation, durable updates and snapshot recovery. Compare a hosted provider's data residency and operating cost with a self-hosted CRDT relay using two disconnected writers. A revision counter supports conflict detection today; implementing merge, presence and comments requires a separate stage.

Stage 3 needs an explicit publication snapshot, public metadata and author attribution. Every discovery and direct-read query must check publication and moderation state. Test unpublish from both views and verify subsequent private edits never alter published text. Bookmarks reference publication IDs.

Stage 4 adds consented profile fields, opt-in notifications and moderator review history. Blocking applies to discovery, direct interactions and notifications. Human review and reporting are launch dependencies for Stage 3 even if the expanded moderation console ships later.
