# Development changelog

## 2026-12-03 · Personal workspace release candidate

- Added a monthly agenda of task deadlines and academic date ranges, source links, and an empty state. Previous/next navigation includes periods spanning the year boundary.
- Added Cloud rename, color selection, dependent-content preview and confirmed removal of empty Clouds. Added title search to the private notebook.
- Fixed registration redirects when the site is mounted under /Kumo and repaired task editing controls that were clipped in the Cloud view.
- Removed case-colliding Git paths, supplied the missing local config example and preserved pending email verification when upgrading an existing schema.
- Added automated local auth, native email confirmation and password recovery, workspace, layout persistence and synthetic legacy migration checks. The release ledger links implementation to test outcomes.

## 2026-12-03 · Note sharing foundation

- A saved notebook has a Share action. Its owner can invite an existing verified username, change access and revoke a grant.
- Shared notes in the sidebar lists pending invitations and previously accepted documents. Recipients can decline, accept or reopen notes. The note owner's Cloud hierarchy stays private.
- Existing-note saves compare revisions. A conflicting save returns a recoverable draft. The editor offers basic text editing when the external Quill script is unavailable.
- Fresh-install schema includes titled notes, note revisions, task detail fields, optional widget instances and per-account tour completion. Apply the separate sharing migration to existing installations.
- Account setup and tour startup consult server state. A browser previously used by another account can start setup again.
- Figma contains six draft frames covering note sharing, recovery and later collaboration/community concepts. See the [release ledger](IMPLEMENTATION_STATUS.md) for scope and outstanding work.
