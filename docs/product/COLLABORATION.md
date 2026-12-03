# Kumo collaboration release specification

This extends the [personal workspace PRD](../PRD.md). The initial audience is a student sharing lecture notes with a classmate or a professional inviting a reviewer. These personas are working assumptions. Measure invitation acceptance, successful shared saves, conflicts and post-revocation denials using test accounts first.

| ID and stage | Story and workflow | Acceptance / regression case |
|---|---|---|
| SHARE-01 · 1 | As an owner I open a saved note, choose Share, enter an existing username and grant viewer or editor access. | Only the owner manages the recipient list. Self-invitation is rejected. Duplicate invitations leave the original grant intact. |
| SHARE-02 · 1 | As a recipient I open Shared notes, see the inviter and title, then accept or decline. | Pending grants expose invitation metadata only. Decline removes the invitation. Accepting opens only the selected document. |
| SHARE-03 · 1 | As an editor I save changes while the owner may have another tab open. | All existing-note writes match the loaded revision. A stale save preserves the newer stored version and lets the author recover their draft. Viewers can read only. |
| SHARE-04 · 1 | As an owner I change permissions or revoke an accepted or pending invitation. | Every subsequent read and write uses current permissions. An old editor tab loses write access immediately. Personal tasks and sibling notes remain private. |
| COLLAB-01 · 2 | As a classmate I comment or edit alongside a teammate and reconnect after an interruption. | Test two writers, convergence after disconnect, identity attribution, presence expiry, commenter limits, revision recovery and revocation during sync. Evaluate a Quill-compatible CRDT and authenticated socket provider before choosing deployment. |
| SPACE-01 · 2 | As a member I join a Cloud and open explicitly included items. | Membership and item inclusion are both required. Removal ends inherited access. Transfer requires consent of the new owner and an audit record. |
| PUB-01 · 3 | As an author I preview a separate publication with description, category and tags. As a reader I discover, search and bookmark it. | Private edits never change a publication implicitly. Unpublishing removes discovery and direct access. Test filters, comments, reports, blocking and moderation before public launch. |
| PROFILE-01 · 4 | As a creator I choose what appears publicly and which notifications reach me. | Public views expose only consented fields. Test attribution, restricted content explanations, moderator-only decisions, preferences and block enforcement. |

Private is the starting condition. Ownership stays with the original author. Revoking access prevents future server reads but cannot erase copies already obtained. Stage 1 deletes invitation rows on decline, revoke, recipient deletion or source note deletion. Later publication, revision retention and moderation retention policies need review before those features ship. Public sharing links and ownership transfer are outside Stage 1.

Design reference: [Kumo 2.0](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7). Draft designs require review. Test Stage 1 through owner, viewer and editor sessions, including failed saves, refresh and permission changes. Treat later stages as planned.
