# LearnFlow — Architecture

LearnFlow is a role-based **Institute Management System** written in plain PHP 8
and MySQL 8. It deliberately avoids a framework so that the project stays easy
to understand and maintain, but it follows the same ideas a framework would:
one entry bootstrap, a small shared core, repositories for data access, and a
single design system for the UI.

```
LearnFlow/
├── index.php                  → redirects to the user's portal or the login page
├── auth/                      → login, logout, registration wizard, forgot/reset password
├── admin/  coordinator/  teacher/  student/  parent/
│   ├── includes/bootstrap.php → role gate + layout context for that portal
│   └── *.php                  → one file per page (controller + view)
├── payments/                  → shared demo checkout + receipts (student/parent/admin)
├── account/                   → small shared POST endpoints (e.g. mark notifications read)
├── includes/
│   ├── core/                  → framework-like core (autoloaded classes + helpers)
│   ├── repositories/          → data access / business rules shared by several pages
│   ├── pages/                 → shared pages included by thin role wrappers
│   └── partials/              → layout: head, sidebar, top bar, footer, error page
├── config/
│   ├── app.php                → app settings (session timeouts, lockout, password policy…)
│   ├── db.php                 → creates the global mysqli $conn from env variables
│   └── navigation.php         → grouped sidebar menus for every role
├── assets/css/                → tokens.css, base.css, layout.css, components.css, auth.css, pages/*.css
├── assets/js/app.js           → drawer, collapsible menu, theme, dropdowns, confirm modal, CSRF
├── database/                  → learnflow_db.sql (schema), seed_data.sql, migrations/
├── storage/logs/app.log       → application log (never web-accessible)
├── tests/unit/                → PHPUnit tests for the core classes
├── tests/smoke/               → HTTP page smoke test (run.php) + end-to-end workflows (workflows.php)
└── docs/                      → this file + docs/testing (test plan, test cases, results)
```

## Request lifecycle

Every portal page starts with one line:

```php
require __DIR__ . '/includes/bootstrap.php';   // e.g. teacher/includes/bootstrap.php
```

which does the following:

1. `includes/core/bootstrap.php`
   - defines `BASE_PATH`, loads `helpers.php`, registers the class autoloader
     (`includes/core/*` and `includes/repositories/*`);
   - sends security headers (CSP, X-Frame-Options, nosniff, Referrer-Policy);
   - `Session::start()` — hardened cookie, idle/absolute timeout, periodic ID regeneration;
   - `config/db.php` — global `$conn` (mysqli, exceptions enabled, utf8mb4), using the settings in `config/database.php`;
   - `Auth::boot($conn)` — logs the user out if the account was suspended or the browser fingerprint changed;
   - `Csrf::verifyRequest()` — **every POST must carry a valid `csrf_token`**.
2. `Auth::requireRole('Teacher')` — anonymous users go to the login page, users of
   another role go back to their own dashboard. Accounts flagged
   `must_change_password` are sent to Change Password first.
3. `extract(Portal::context('Teacher'))` — sidebar groups, portal label, page CSS.

The page then handles POST (validate → write → `Flash` → `redirect`, the
Post/Redirect/Get pattern), loads data for GET, sets `$pageTitle` /
`$pageSubtitle`, and renders between `layout_top.php` and `layout_bottom.php`.

## Roles and access

| Role | Portal | Scope |
|---|---|---|
| Admin (`super_admin`, `registrar`, `finance_officer`) | `admin/` | Super admin: everything. Registrar: people, approvals, departments, courses, classrooms. Finance officer: payments, outstanding fees. |
| AcademicCoordinator | `coordinator/` | Courses they are assigned to in `course_coordinator_assignments`, or every course of the department they head (`departments.head_coordinator_id`). |
| Teacher | `teacher/` | Batches they are assigned to in `batch_teachers` (lead or assistant). |
| Student | `student/` | Their own enrolments, work and payments. |
| Parent | `parent/` | Only children linked in `parent_student` (approved link requests); the top-bar switcher selects the active child. |

Admin sub-levels are filtered in `config/navigation.php` (`levels`) and enforced
on each page with `Auth::requireAdminLevel([...])`.

## Core classes (`includes/core`)

| Class | Purpose |
|---|---|
| `Session` | Secure session start, timeouts, regeneration, destroy. |
| `Auth` | `attempt()` login (role from DB), `login()`, `logout()`, `requireRole()`, `requireAdminLevel()`, `hasAdminLevel()`, `id()`, `role()`, `name()`. |
| `Csrf` | `Csrf::field()` hidden input, automatic verification of every POST. |
| `RateLimiter` | Locks an account after 5 failures / an IP after 20 failures in 15 minutes. |
| `Validator` | Fluent server-side validation (`required`, `email`, `phone`, `nic`, `date`, `in`, `numeric`, `password`, `matches`, `check`). |
| `Crypto` | AES-256-GCM encryption for NIC numbers and medical notes; HMAC blind index for unique lookups. |
| `Db` | Prepared-statement helpers: `all`, `one`, `value`, `exec`, `insert`, `transaction`; `userMessage()` / `friendlyError()` turn exceptions into safe messages (trigger rule text is shown, raw SQL errors are logged, never displayed). |
| `Flash` | One-time success / error / warning / info messages after redirects. |
| `AuditLog` | Writes security-relevant actions to `audit_logs`. |
| `Notifier` | In-app notifications (bell menu). |
| `Portal` | Layout context and active-menu detection. |

Helpers (`helpers.php`): `e()`, `url()`, `asset()`, `redirect()`, `back()`,
`is_post()`, `input()`, `input_int()`, `old()`, `money()`, `amount()`,
`format_date()`, `format_datetime()`, `time_ago()`, `initials()`,
`role_label()`, `status_badge()`, `config()`, `app_log()`, `abort()`,
`inline_safe_mime()`.

Error handling pattern used by every POST handler:

```php
try {
    Db::transaction($conn, fn () => SomeRepository::doWork($conn, ...));
    Flash::success('Saved.');
    redirect('role/page.php');
} catch (RuntimeException $e) {      // business rule broken (also catches DB errors)
    Flash::error(Db::userMessage($e));
} catch (Throwable $e) {
    Flash::error(Db::friendlyError($e, 'Could not save. Please try again.'));
}
```

## Repositories (`includes/repositories`)

| Repository | Used by |
|---|---|
| `AdminRepository` | Admin portal: people, departments, courses, classrooms, payments, reports. |
| `CoordinatorRepository` | Coordinator portal: course scope, batches + teacher assignment, timetable, approvals of resources. |
| `TeacherRepository` | Teacher portal: batch scope, modules, grading, safe file streaming. |
| `RegistrationService` | Registration wizard, admin approvals, parent "My Children". |
| `ParentRepository` | Parent bootstrap (children, active child), staff list for meetings. |
| `PaymentRepository` | Demo checkout, receipts, outstanding fees. |
| `MeetingRepository` | Parent meeting requests + teacher/coordinator inbox. |
| `EmergencyContactRepository` | Parent emergency contacts (encrypted medical fields) + read-only staff view. |
| `MessageRepository` | Shared messages page with role-based recipient rules. |

## Shared pages (`includes/pages`)

Thin wrappers such as `teacher/meetings.php` load their role bootstrap and then
include a shared page, so the same feature is implemented once:

`change_password.php`, `notifications.php`, `messages.php`, `meetings_inbox.php`.

## Key workflows

- **Registration** — Student (active immediately, gets `LF-STU-####`), Parent
  (active; optional child-link request), Teacher applicant (forced to `pending`
  by a DB trigger until approved in *Admin → Approvals*). Admin and coordinator
  accounts are created by staff only.
- **Parent ↔ child link** — parent supplies registration number + date of
  birth; the registrar approves (the queue shows whether the DOB matched).
- **Enrolment & payment** — student enrols (enrolment `Pending`) → pays in the
  demo checkout (`payments/checkout.php`) → enrolment becomes `Active`, receipt
  `LF-R-####` is issued. Tute purchases move `pending → completed`.
  No real gateway is used (university demo); only the card's last 4 digits are stored.
- **Parent–teacher meetings** — parent requests (only to the child's teachers or
  coordinators) → staff confirm / propose a new time / decline → parent can
  accept a proposed time or cancel → staff mark it completed.
- **Teaching assignment** — coordinators assign lead/assistant teachers to
  batches; the timetable trigger prevents room/teacher clashes. A trigger on
  `batch_teachers` keeps the course-level `teacher_courses` table in step, so the
  older business-rule triggers (assessments, discussions, resources) accept every
  teacher of a batch.

## Database changes

- Fresh install: `database/learnflow_db.sql` (schema, views, triggers, procedures) + `database/seed_data.sql`.
- Upgrading an older copy: run `database/migrations/001_realistic_scope.sql`, then `002_batch_teacher_sync.sql`.

## Security summary

- Passwords: bcrypt (`password_hash`), policy ≥ 8 chars with upper, lower and digit; automatic rehash.
- Sessions: HttpOnly + SameSite=Lax cookies (Secure on HTTPS), strict mode, 30 min idle / 8 h absolute timeout, ID regeneration on login and every 15 min, user-agent binding, account status re-checked on every request.
- CSRF token on every POST; all state-changing actions (including delete and logout) are POST only.
- Brute-force lockout; generic login error messages; password reset tokens stored as SHA-256 hashes, 30-minute expiry, single use.
- All SQL uses prepared statements; all output is escaped with `e()`.
- Sensitive personal data encrypted at rest (AES-256-GCM).
- Security headers incl. Content-Security-Policy; `storage/`, `config/`, `includes/`, `database/`, `uploads/`, `tests/`, `tools/`, `docs/`, `docker/`, `vendor/` and dotfiles are not web-accessible (`.htaccess`); files are served through permission-checking scripts, and only PDF/images/video/audio/plain text may open inline (anything else downloads).
- Audit log of logins, approvals, payments, profile and emergency-contact changes.

## UI conventions

- One design system: `tokens.css` (light + dark), `base.css`, `layout.css`,
  `components.css`. Portal-specific extras live in `assets/css/pages/<role>.css`.
- Font Awesome 6 **solid** icons (`fa-solid fa-…`), Inter font, no emoji.
- Building blocks: `.card` (`.card-header`, `.card-body`), `.stat-grid` + `.stat-card`,
  `.table` inside `.table-responsive`, `.form-grid` + `.form-field`, `.btn`
  (`btn-primary`, `btn-secondary`, `btn-ghost`, `btn-danger`, `btn-success`, `btn-sm`),
  `status_badge()`, `.tabs`, `.empty-state`, `.list` + `.list-item`, `.kv-list`, `.alert-*`.
- Dangerous actions use `<form method="post">` with a `data-confirm="…"` attribute (styled modal).
