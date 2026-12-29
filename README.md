# LearnFlow — Institute Management System

A web system for a private institute. Admins, coordinators, teachers,
students and parents each get their own portal after logging in.

## Technologies

| Part | Technology |
|---|---|
| Backend | PHP 8 (plain PHP, no framework) |
| Database | MySQL / MariaDB |
| Frontend | HTML, CSS, JavaScript |
| Web server | Apache (comes with XAMPP) |

## What you need

- **XAMPP** with PHP 8.1 or newer: <https://www.apachefriends.org/>
- A web browser (Chrome, Edge or Firefox)

Nothing else is needed.

## How to run


1. Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.
2. Copy the project folder into `htdocs` and name it `LearnFlow`.
   - Windows: `C:\xampp\htdocs\LearnFlow`
   - macOS: `/Applications/XAMPP/htdocs/LearnFlow`
3. Open <http://localhost/phpmyadmin>, click **Import**, and import these two files in order:
   1. `database/learnflow_db.sql` (creates the database)
   2. `database/seed_data.sql` (adds demo data)
4. Open <http://localhost/LearnFlow>.
5. Log in with a demo account below.

Database settings are in `config/database.php`. The defaults work with a
fresh XAMPP (user `root`, no password).

## Demo accounts

Password for every account: **`Password@123`**

| Role | E-mail |
|---|---|
| Admin | `admin@learnflow.demo` |
| Coordinator | `coordinator@learnflow.demo` |
| Teacher | `saman.perera@learnflow.demo` |
| Student | `alice.perera@learnflow.demo` |
| Parent | `kamal.perera@learnflow.demo` |

Tip: on the login page, open **Demo accounts** and click one to fill the form.

## Things to try

- **Register** a new student, parent or teacher (*Create an account*).
- **Approve** new teachers and parent links as Admin → *Approvals*.
- **Enrol and pay** as a student. The payment is only a demo; use card
  `4242 4242 4242 4242`, any future date and any CVC.
- **Request a meeting** with a teacher as a parent.
- **Update emergency contacts** as a parent (*Family → Emergency Contacts*).
- **Make a timetable** as a coordinator.

## Common problems

| Problem | Fix |
|---|---|
| "Service temporarily unavailable" | MySQL is not running, or the password in `config/database.php` is wrong. |
| "Not Found" page | Check that the folder is `htdocs/LearnFlow`. |
| Apache does not start | Port 80 is busy (Skype/IIS). Close that program, or change Apache's port. |
| Error when importing | Delete the `learnflow_db` database in phpMyAdmin and import both files again. |
| Cannot log in | Password is `Password@123`. After 5 wrong tries, wait 15 minutes. |
| Logged out suddenly | Sessions end after 30 minutes of no activity. Log in again. |

**Start again with fresh demo data:** delete `learnflow_db` in phpMyAdmin
and import the two files again.

## Folder structure

```
admin/  coordinator/  teacher/  student/  parent/   pages for each role
auth/          login, register, password reset
payments/      demo checkout and receipts
includes/      shared PHP code (login, security, database queries)
config/        settings (database.php = database settings)
assets/        CSS, JavaScript
database/      SQL files (schema + demo data)
tests/         automated tests
docs/          architecture and testing documents
```

## More information

- How the code is organised: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Test plan, test cases and results: [docs/testing/](docs/testing/)
- Run the tests (with XAMPP's PHP, while the site is running):
  `php tests/smoke/run.php http://localhost/LearnFlow`

## Optional: Docker

Only if you already use Docker Desktop and do not want XAMPP:

```bash
docker compose up -d --build
```

Then open <http://localhost:8090>. Stop it with `docker compose stop`.
