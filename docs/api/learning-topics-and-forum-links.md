# Learning Topics and Forum Links API

All endpoints require a Sanctum-authenticated user.

## Learning Topics

Read access requires `materials-topic.view`, `materials-topic.manage`, `manage_learning_content`, or `manage_global_settings`. Mutations require `materials-topic.manage`, `manage_learning_content`, or `manage_global_settings`.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/v1/learning/topics` | List active topics; supports `search` and `include_inactive` |
| POST | `/api/v1/learning/topics` | Create a topic |
| PUT | `/api/v1/learning/topics/{id}` | Update name, group, description, order, or active state |
| DELETE | `/api/v1/learning/topics/{id}` | Deactivate a topic without removing its record |

Create requires `name`. `code` is optional and is generated from the name when omitted. Topic codes are unique slugs. `group`, `description`, `sort_order`, and `is_active` are optional.

## Forum Links

Read access requires `component-definition.view`, `component-forum.manage`, `manage_learning_content`, or `manage_global_settings`. Mutations and form options require `component-forum.manage`, `manage_learning_content`, or `manage_global_settings`.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/v1/admin/component-forum-options` | Return up to 100 programs and active student accounts for the create form |
| GET | `/api/v1/admin/component-forums` | List and filter active entries; supports `search`, `status`, `program_id`, and `per_page` |
| POST | `/api/v1/admin/component-forums` | Create a manual student/program entry |
| PUT | `/api/v1/admin/component-forums/{id}` | Update its title or HTTPS WhatsApp group link |
| DELETE | `/api/v1/admin/component-forums/{id}` | Deactivate an entry without deleting its record |

Create requires `student_id`, `program_id`, and `title`. The student must have an active student account. A missing group link creates a `pending_link` entry; adding an HTTPS link changes it to `active`. Deleting an entry sets `row_status` to inactive.

Forum entries are created manually. Automatic queue creation after enrollment and student notifications are not implemented.
