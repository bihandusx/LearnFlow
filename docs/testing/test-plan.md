# LearnFlow — Test Plan

## 1. Purpose

Show that LearnFlow works as an institute management system for all five
roles (Admin, Academic Coordinator, Teacher, Student, Parent), that each role
can only reach its own data, and that the security requirements (sessions,
CSRF, encryption, lockout) hold. This plan answers the lecturer's request for
"QA with test cases and results".

## 2. Scope

**In scope**

| Area | Examples |
|---|---|
| Authentication | login by e-mail (role taken from the database), lockout, password reset, forced password change, logout, session timeout |
| Registration | 4-step wizard for students, parents and teacher applicants; validation rules |
| Approvals | teacher applications, parent→child link requests, admin levels |
| Role portals | every sidebar page of all five portals loads without errors |
| Academic workflows | enrolment, demo payment + receipt, assignments, attendance, resources, timetable |
| Parent features | multi-child switcher, meeting requests, emergency contact information, messages |
| Security | access control between roles and between users, CSRF, encryption at rest, file access, HTTP headers, blocked folders |
| UI | consistent theme, light/dark mode, collapsible grouped sidebar, mobile drawer, confirm dialogs |

**Out of scope** — real payment gateways (the checkout is a documented
simulation), e-mail delivery (reset links are shown on screen in demo mode),
load/performance testing, browsers older than the last two versions.

## 3. Test levels and approach

| Level | Tool | What it covers | How to run |
|---|---|---|---|
| Unit | PHPUnit 10 (`tests/unit`) | Core classes: `Validator`, `Crypto`, `Csrf`, `RateLimiter`, `Db` error messages, helpers, redirect safety, Luhn check | `php vendor/bin/phpunit` |
| Page smoke | `tests/smoke/run.php` | Signs in as 7 demo accounts, opens every sidebar + detail page, checks HTTP 200 and no PHP warnings, cross-role and ownership refusals | `php tests/smoke/run.php http://localhost/LearnFlow` |
| Workflow (end-to-end) | `tests/smoke/workflows.php` | Real forms with CSRF tokens: registration → enrolment → payment → receipt, teacher approval, parent link, meetings, emergency contact, messages, lockout, logout | `php tests/smoke/workflows.php http://localhost/LearnFlow` |
| Manual UI | Browser (Chrome) | Theme, sidebar groups, mobile drawer, dark mode, confirm modal, print receipt | Steps in `test-cases.md` |
| Static | `php -l` on every file | Syntax errors | see README |

Test design techniques: equivalence partitioning and boundary values for
validation (age 16/18, instalment minimum, password length), state-transition
testing for enrolments, payments and meetings, and negative/abuse cases for
security (wrong role, another user's record, missing CSRF token, tampered
ciphertext).

## 4. Environment

- Main setup: XAMPP (Apache + PHP 8.1 or newer + MariaDB/MySQL), site at
  http://localhost/LearnFlow. The `php` commands above use XAMPP's PHP.
- Optional setup: Docker Desktop with `learnflow-web` (PHP 8.2 + Apache) and
  `learnflow-db` (MySQL 8.0) at http://localhost:8090; run the same commands
  with `docker exec learnflow-web php /var/www/html/...` (see README).
  The results in `test-results.md` were recorded on this Docker setup.
- Data: `database/learnflow_db.sql` + `database/seed_data.sql` (freshly imported)
- Demo accounts: see README (password `Password@123`)

## 5. Entry and exit criteria

**Entry:** web server and database running, database created from the current schema and
seed, `php -l` reports no syntax errors.

**Exit:** all automated suites pass; all manual cases executed; no open
defect of severity *High* or *Critical*; known limitations documented.

## 6. Defect handling

Defects found during testing are recorded in `test-results.md` with severity
(Critical / High / Medium / Low), the fix and the re-test result.

## 7. Risks

| Risk | Mitigation |
|---|---|
| Test data left behind by workflow tests | Each run uses unique e-mails; reset by re-importing the two database files (Docker: `docker compose down -v && docker compose up -d`) |
| Shared lab IP triggers lockout | IP limit (20) is higher than the account limit (5); covered by unit tests |
| Seed IDs change | Smoke test reads navigation from `config/navigation.php`; detail-page IDs are documented in the script |
