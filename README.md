# LearnFlow — Institute Management System

LearnFlow is a role-based management system for a private educational
institute, built with plain **PHP 8 + MySQL 8** (no framework). It covers five
portals:

| Portal | Who | Main features |
|---|---|---|
| Admin | Super admin, Registrar, Finance officer | Students, teachers, coordinators, parents, admin staff, approval queue, departments, courses, classrooms, payments, outstanding fees, announcements, audit log, settings |
| Academic Coordinator | Several coordinators, each with their own courses / department | Academic terms, batches + teacher assignment, weekly timetable (clash-checked), exam schedules, resource and recording approvals, learning outcomes, question bank, reports, meetings |
| Teacher | Many teachers, lead or assistant per batch | My batches, modules, resources, attendance, assignments, quizzes, grading, students (incl. emergency info), messages, meetings |
| Student | Self-registered students | Courses and enrolment, materials, assignments, quizzes, exams, grades, attendance, schedule, tute store, payments and receipts |
| Parent | Parents linked to one or more children | Child switcher, progress, results, attendance, payments, **meeting requests with teachers**, **emergency contact information**, messages |

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the structure and
[docs/testing/](docs/testing/) for the test plan, test cases and results.

## Run it with Docker (recommended)

Requirements: Docker Desktop.

```bash
docker compose up -d --build
```

Open **http://localhost:8090**. The first start creates the database from
`database/learnflow_db.sql` and fills it with `database/seed_data.sql`.

| Task | Command |
|---|---|
| Stop | `docker compose stop` |
| Reset to fresh demo data | `docker compose down -v && docker compose up -d` |
| MySQL from your computer | host `127.0.0.1`, port `3307`, user `root`, password `root`, database `learnflow_db` |
| Application log | `storage/logs/app.log` |

## Run it with XAMPP / MAMP

1. Copy the folder into `htdocs` (any folder name works, e.g. `htdocs/LearnFlow`).
2. In phpMyAdmin import `database/learnflow_db.sql`, then `database/seed_data.sql`.
3. Database settings are read from environment variables (`DB_HOST`,
   `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME`) and default to
   `localhost / 3306 / root / root / learnflow_db`. XAMPP's root password is
   usually **empty**: either set `SetEnv DB_PASS ""` in Apache, or change the
   default in `config/db.php`.
4. Make sure Apache has `mod_rewrite` and `AllowOverride All`, so the
   `.htaccess` files can protect `config/`, `includes/`, `database/`, `uploads/` …
5. Open `http://localhost/LearnFlow/`.

Upgrading a database created with an older version? Run the scripts in
`database/migrations/` in order (001, then 002).

## Demo accounts

Every demo account uses the password **`Password@123`**. On the login page
(outside production) the accounts are also listed and can be clicked to fill
the form.

| Role | E-mail | Notes |
|---|---|---|
| Super admin | `admin@learnflow.demo` | Everything |
| Registrar | `registrar@learnflow.demo` | People, approvals, academics |
| Finance officer | `finance@learnflow.demo` | Payments, outstanding fees |
| Coordinator | `coordinator@learnflow.demo` | Head of Computing department |
| Coordinators | `ruwan.j@` · `dilani.s@` · `tharindu.b@learnflow.demo` | Other courses / departments |
| Teacher | `saman.perera@learnflow.demo` | Web development, Python |
| Teacher | `nadeesha.fernando@learnflow.demo` | Database Management Systems |
| Teachers | `ishara.m@` · `kasun.w@` · `anjali.r@` · `roshan.d@learnflow.demo` | |
| Student | `alice.perera@learnflow.demo` | Several active courses |
| Students | `nimal.silva@` · `kavindi.jay@` · `hiruni.f@` · `minuri.s@` … `@learnflow.demo` | |
| Parent | `kamal.perera@learnflow.demo` | Two children (Alice and Nimal) |
| Parents | `sunethra.s@` · `lalith.f@learnflow.demo` | One child each |
| Parent | `ayesha.g@learnflow.demo` | No child linked yet (shows the link-request flow) |
| Teacher applicant | `sanduni.h@learnflow.demo` | Pending — cannot sign in until the registrar approves |

Everyone signs in on the same page; the portal is chosen from the account's
role in the database.

## Main workflows to try

1. **Register** (`Create account`): student, parent (optionally with the
   child's registration number + date of birth) or teacher applicant.
2. **Approve** as `registrar@`: Admin → Approvals (teacher applications,
   parent–child links).
3. **Enrol and pay** as a student: Courses → Enrol → demo checkout (use card
   `4242 4242 4242 4242`, any future expiry, any CVC) → receipt; the
   enrolment becomes Active. Payments are a **simulation** for this
   university project — no money moves and only the last 4 digits are stored.
4. **Parent–teacher meeting**: parent → Meeting Requests → teacher → Parent
   Meetings (confirm, propose a new time or decline).
5. **Emergency contact**: parent → Family → Emergency Contacts; medical
   details are encrypted in the database; teachers see them read-only on the
   student's page.
6. **Timetable**: coordinator → Timetable; clashes of room or teacher are rejected.

## Tests

Run inside the web container:

```bash
# Unit tests (PHPUnit) - first time only: install dev dependencies
docker run --rm -v "$PWD":/app -w /app composer:2 install --ignore-platform-req=ext-mysqli
docker exec -w /var/www/html learnflow-web vendor/bin/phpunit

# Every page of every portal, access control, security headers
docker exec learnflow-web php /var/www/html/tests/smoke/run.php

# End-to-end workflows (creates test accounts; reset the DB afterwards if you like)
docker exec learnflow-web php /var/www/html/tests/smoke/workflows.php

# Syntax check of all PHP files
docker exec learnflow-web bash -c 'cd /var/www/html && find . -name "*.php" -not -path "./vendor/*" -exec php -l {} \; | grep -v "No syntax errors"'
```

## Project structure (short)

```
auth/            login, logout, registration wizard, password reset
admin/ coordinator/ teacher/ student/ parent/   one PHP file per page
payments/        shared demo checkout and receipts
includes/core/   bootstrap, Auth, Session, Csrf, Validator, Crypto, Db, ...
includes/repositories/   data access and business rules
includes/pages/  pages shared by several roles (messages, meetings, ...)
config/          app settings, database connection, sidebar navigation
assets/          CSS design system (light/dark) and app.js
database/        schema, seed data, migrations
tests/           PHPUnit + smoke/workflow tests
docs/            architecture and testing documents
```
