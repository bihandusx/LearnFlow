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

## Run it with XAMPP (recommended)

Requirements: [XAMPP](https://www.apachefriends.org/) with PHP 8.1 or newer
(Windows, macOS or Linux). Nothing else needs to be installed.

1. Start **Apache** and **MySQL** in the XAMPP control panel.
2. Copy this folder into XAMPP's `htdocs` folder as `htdocs/LearnFlow`
   (Windows: `C:\xampp\htdocs`, macOS: `/Applications/XAMPP/htdocs`).
3. Open **http://localhost/phpmyadmin** → *Import*, and import
   `database/learnflow_db.sql`, then `database/seed_data.sql`
   (the first file creates the `learnflow_db` database).
4. Open **http://localhost/LearnFlow**.
5. Sign in with one of the [demo accounts](#demo-accounts) below.

Database settings live in one file, [config/database.php](config/database.php).
The defaults match a fresh XAMPP (`localhost`, port `3306`, user `root`, empty
password). If your MySQL has a password, change it there.

**MAMP instead of XAMPP:** same steps with MAMP's `htdocs`; in
`config/database.php` set the port to `8889` and the password to `root`.

Good to know:

- Reset to fresh demo data: in phpMyAdmin drop `learnflow_db`, then import the
  two files again.
- Upgrading a database created with an older version? Run the scripts in
  `database/migrations/` in order (001, then 002).
- The `.htaccess` files keep `config/`, `includes/`, `database/`, `uploads/` …
  private. XAMPP allows them by default; on other Apache setups make sure
  `AllowOverride All` is on.
- Application log: `storage/logs/app.log`.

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

Run from the project folder with XAMPP's PHP (Windows: `C:\xampp\php\php.exe`,
macOS: `/Applications/XAMPP/xamppfiles/bin/php`; written as `php` below).
The smoke and workflow tests need the site running at the URL you pass.

```bash
# Every page of every portal, access control, security headers
php tests/smoke/run.php http://localhost/LearnFlow

# End-to-end workflows (creates test accounts; reset the DB afterwards if you like)
php tests/smoke/workflows.php http://localhost/LearnFlow

# Unit tests (PHPUnit) - first time only: install dev dependencies with Composer
composer install
php vendor/bin/phpunit
```

With Docker, run the same tests inside the web container:

```bash
docker exec learnflow-web php /var/www/html/tests/smoke/run.php
docker exec learnflow-web php /var/www/html/tests/smoke/workflows.php
docker exec -w /var/www/html learnflow-web vendor/bin/phpunit
```

## Project structure (short)

```
auth/            login, logout, registration wizard, password reset
admin/ coordinator/ teacher/ student/ parent/   one PHP file per page
payments/        shared demo checkout and receipts
includes/core/   bootstrap, Auth, Session, Csrf, Validator, Crypto, Db, ...
includes/repositories/   data access and business rules
includes/pages/  pages shared by several roles (messages, meetings, ...)
config/          app settings, database settings (database.php), sidebar navigation
assets/          CSS design system (light/dark) and app.js
database/        schema, seed data, migrations
tests/           PHPUnit + smoke/workflow tests
docs/            architecture and testing documents
docker/, docker-compose.yml   optional Docker setup (not needed for XAMPP)
```

## Optional: run it with Docker

If you have Docker Desktop and do not want to install XAMPP:

```bash
docker compose up -d --build
```

Open **http://localhost:8090**. The first start creates the database and
loads the demo data automatically.

| Task | Command |
|---|---|
| Stop | `docker compose stop` |
| Reset to fresh demo data | `docker compose down -v && docker compose up -d` |
| MySQL from your computer | host `127.0.0.1`, port `3307`, user `root`, password `root`, database `learnflow_db` |
