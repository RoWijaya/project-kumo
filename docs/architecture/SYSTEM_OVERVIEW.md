# Kumo personal workspace

```mermaid
flowchart LR
  B[Browser] --> A[Apache and PHP]
  A --> S[PHP session and CSRF checks]
  S --> R[Dashboard, editor and form handlers]
  R --> D[(MariaDB / InnoDB)]
  R --> M[Verification and recovery SMTP]
  B --> Q[Quill CDN or local text fallback]
  A --> G[Optional Google OAuth]
```

The landing and sign-in pages are ordinary HTML. The protected PHP pages check the session before reading personal data. The dashboard renders a snapshot of Clouds, academic terms, notes, tasks and widget preferences. JavaScript submits settings and widget changes with CSRF tokens. Cloud and note links carry resource identifiers; the session supplies the owner or recipient identity.

## Database map

The [fresh-install DDL](../../assets/database/schema.sql) is the field-level dictionary, including types, defaults, keys, indexes and cascade rules.

| Entity | Relationship and purpose |
|---|---|
| userdata | Account root. Username and email are unique. Verification, setup, tour and auth version belong to the account. |
| clouds | Owner → many Clouds. Optional self-reference represents a parent. A joint owner/parent index supports navigation. |
| academic_terms, class_schedules | Academic metadata keyed by Cloud. They hold actual date boundaries where known. A week number alone has no calendar date. |
| notes, note_shares | Multiple titled notes per Cloud. Content, revision and last update belong to the note. A unique note/recipient pair records pending or accepted access. |
| tasks | A Cloud owns the task's context. User ID, due date and completion state scope task lists. |
| dashboard_widgets, user_preferences | Ordered widget instances and per-account section/appearance preferences have independent lifecycles. |
| remember_tokens, password_reset_tokens, email_verification_tokens | Account-scoped authentication material has expiry; the server stores token hashes for validation. |
| auth_rate_limits | Time-indexed scope and hashed key support rate limiting. |

## Decisions

**Calendar projection, accepted.** A second event table would need duplicate writes whenever an assignment or exam date changes. The month view instead reads tasks plus term and class ranges, intersects academic ranges with the requested month, and links to their source. Dates use civil calendar days. Task completion remains visible in the calendar. A future standalone event must have its own explicit source.

**Cloud deletion, accepted.** InnoDB has cascading foreign keys. The user-facing operation therefore locks the owned Cloud, counts its dependents and permits deletion only when empty and explicitly confirmed. This makes the normal UI safe for a user who accidentally selects a semester. Cascading removal of populated workspaces needs a separate review and recovery design.

**Note access and revision handling.** See the [sharing decision](NOTE_ACCESS.md). Source-level separation of personal and shared data also applies to calendar and Cloud management. Receiving a shared note does not expose the owner's dates or Cloud settings.
