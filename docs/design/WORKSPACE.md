# Workspace design reference

[Kumo 2.0 Figma file](https://www.figma.com/design/MTzQ7UsiAP9fk9YLTl4ub7). The core flow frames are editable wireframes at 1080, 768 and 390 pixels. They establish hierarchy and navigation for review. Approval, production parity and a full component-state audit are outstanding.

The Home screen leads with a greeting and My Clouds. Arrange Your Sky customizes optional widgets. Auto Organize creates academic structure. A Cloud opens its own notes and tasks. Its Manage Cloud page previews content before deletion. The monthly calendar uses an agenda so a single deadline is readable at phone width and an empty month can stay empty.

Use the semantic colors from assets/css/main.css: page, surface, ink, muted, line, accent, error and focus ring. Support the existing theme, accent and motion preferences. The Figma file contains reusable sharing controls, light/dark variables and a brand component. The application uses CSS variables and semantic form controls. Alert and status feedback must stay readable without color, keyboard users must be able to reach every action, and controls must remain reachable when enlarged text or a narrow viewport wraps a row.

| Flow | Review responsibilities |
|---|---|
| Registration, login, verification and recovery | Labels, duplicate and invalid fields, mail failure, disabled submission, error focus and link expiry. |
| Home, Cloud, notebook and tasks | Empty, populated and failed-save states. Preserve typed work and make the selected record clear. |
| Calendar and academic setup | Month navigation, deadlines, multi-month periods, links back to source and empty states. |
| Settings and Arrange Your Sky | Keyboard reordering, save feedback, mobile controls, restore defaults and session persistence. |
| Sharing and community | Make current access visible. Review sharing and publication separately before public release. |
