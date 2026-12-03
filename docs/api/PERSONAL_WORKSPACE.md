# Personal workspace entry points

Relative paths are under the project base. Mutations use POST. Protected routes derive identity from the PHP session. Form handlers accept a session CSRF token; JSON setup uses the X-CSRF-Token header and widget saves carry csrf_token in the JSON body. A protected page can redirect an expired session back to login. Clients using JSON should request application/json and inspect both HTTP status and body.

| Route | Input | Result |
|---|---|---|
| GET Main/homepage.php | Optional cloud_id, task_filter (open/completed/all), task_sort (due/priority), note_query (title substring). | Dashboard or owned Cloud, scoped tasks and matching notes. |
| GET Main/calendar.php | Optional month in YYYY-MM format. | HTML monthly agenda. Invalid month returns 400. Includes ranges overlapping the requested month. |
| GET/POST Main/manage_cloud.php?id=N | GET previews dependents. POST action=rename with name and optional color_theme, or action=delete with confirm=yes. | 303 to Cloud or parent after change. Unknown owner/ID returns 404. Occupied Cloud or invalid name/color returns 422. Omitting color preserves the existing value. |
| assets/backend/create_cloud.php | name, location=root/current, current_cloud_id for nested creation. | 201 JSON with id and redirect. Invalid name/location returns 422. Unavailable parent returns 403. |
| assets/backend/add_task.php | cloud_id, submission_token, title, optional due_date, description, priority, category. | Redirect to Cloud. Duplicate token returns 409. |
| assets/backend/update_task.php | task_id, cloud_id and editable task fields. | Redirect after scoped update. |
| assets/backend/toggle_task.php, delete_task.php | task_id and cloud_id. | Toggle completion or remove owned task, then return to its Cloud. |
| assets/backend/manage_term.php | action, term_name, institution, major, term/exam boundary dates; term_id for editing. Auto Organize also accepts subjects/categories. | Updates academic metadata or creates reviewed Cloud structure. |
| assets/backend/save_widgets.php | widgets array with id, type, size, visible and type-specific config. | 200 JSON success or 422 validation error. Replacement happens inside one transaction. Empty array restores defaults. |
| assets/backend/save_preferences.php | theme, accent_color, density, reduce_motion, section visibility flags and first_section. | JSON success after per-user upsert. Invalid enumerated values return 422. Send the complete preference form. |

See the [note API](../architecture/NOTE_ACCESS.md) for sharing, revision conflicts and read permissions. Authentication endpoints under assets/backend include csrf_token.php (GET), register.php, login.php, logout.php, resend_verification.php, verify_email.php (GET confirmation and POST consumption), forgot_password.php and resetpassword.php. Recovery and verification depend on a configured mail transport.
