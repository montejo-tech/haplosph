# Database: Phase 1 foundation

Database name: `tenant_rental_management` (tests use `tenant_rental_management_test`).
Engine: InnoDB, character set utf8mb4. Works with MySQL 8 and MariaDB 10.5+.

Migrations live in `database/migrations/` and are applied in filename order by
`scripts/install.php`. Each file runs once; applied names are recorded in `schema_migrations`.
Change the database only through a new migration file. Never edit a migration that has already run.

## Tables (migration 0001)

| Table | Purpose |
|---|---|
| `organizations` | A business that uses the system. Every business record will carry `organization_id`. |
| `users` | Staff sign-in accounts. Passwords are stored only as `password_hash` (bcrypt). |
| `organization_users` | Links a user to an organization (`status`: active, invited, suspended). |
| `roles` | Named roles per organization. `(id, organization_id)` is unique so roles can be referenced safely. |
| `permissions` | The catalogue of permission keys, for example `payments.record`. |
| `role_permissions` | Which permissions each role holds. |
| `user_roles` | Which roles a user holds inside an organization. A composite foreign key ties each row to a real membership and a role of the same organization. |
| `login_attempts` | Failed and successful sign-ins, used for rate limiting. |
| `password_reset_tokens` | Hashed reset tokens (table created now, used when password reset is built). |
| `activity_logs` | Audit trail: actor, action, record, old and new values, IP address. |
| `settings` | Per-organization configuration key and value pairs. |
| `schema_migrations` | Created by the installer; lists migrations already applied. |

## Relationships (Phase 1)

- An organization has many users through `organization_users`.
- A user has many roles per organization through `user_roles`.
- A role has many permissions through `role_permissions`.
- Permission checks join `user_roles` → `roles` → `role_permissions` → `permissions`, and require the same organization at every join.

## Demo data (development only)

`database/seed.sql` adds one organization, the six roles, the permission catalogue, and six demo
accounts. They are flagged `is_demo = 1` and are refused when `APP_ENV=production`.
The demo password is printed by the installer. Change it or disable the accounts before real use.
