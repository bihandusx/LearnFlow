# LearnFlow — Setup & Status

## Setup
1. Import the database: `database/learnflow_db.sql`, then run
   `database/patch_for_existing_forms.sql` (see the comment at the top of
   that file for why it's needed).
2. Optionally load `database/seed_data.sql` for sample data.
3. Open `config/db.php` and set your own local MySQL password.
4. Run `create_admin.php` once in the browser to create your first Admin
   login, then delete that file (it says so at the top).
5. Visit `index.php` → it sends you to `auth/login.php`.

Everyone logs in from the same page (`auth/login.php`), which has
Student / Teacher / Parent / Admin / Academic Coordinator tabs and
redirects to the right dashboard based on the `role` column in
`user_accounts`.

## What's unified now
- One `config/db.php`, one `auth/login.php` / `registration.php` /
  `logout.php` for every role (previously each of you had your own,
  three different DB schema conventions, and a SQL-injection-prone
  version in 4 of the 5 modules — all replaced by the one that was
  already correct: prepared statements, matching the real schema).
- One shared look: `includes/layout_top.php` + `layout_bottom.php`
  render the sidebar/topbar/branding for every dashboard page, pulling
  from `assets/css/style.css` (merged from the admin/teacher CSS, which
  already shared the same design tokens). Each role's
  `<role>/includes/bootstrap.php` handles the session/role check and
  hands the layout its nav menu — so the whole site now shares one
  header, sidebar pattern, and color scheme instead of 5 different
  ones.
- **Admin**: fully wired to the real schema (`user_accounts`,
  `courses`, correct primary key names).
- **Teacher**: dashboard + all pages converted to the shared layout;
  the module add/edit/delete/list pages now target the real `modules`
  table instead of a table that didn't exist in the database.
- **Student**: dashboard + all ~30 pages converted to the shared
  layout. This module was already the most complete and schema-correct
  of the five — its logic was carried over untouched, just re-skinned.
- **Academic Coordinator**: all ~21 pages converted to the shared
  layout; `learning_resources.php` fixed to target the real table/
  column names (it was pointing at `learning_resource`, which didn't
  exist).
- **Parent**: all 13 pages converted onto the shared layout/sidebar/
  topbar too, so it now looks and navigates like the other four roles
  instead of using its own separate header/sidebar markup. Its own
  page-level CSS (`assets/css/parent-extra.css`) still loads on top for
  the card/table styling specific to those pages.

## What's NOT done yet — needs a decision
**Parent module's database queries.** Its pages are now visually
unified with the rest of the site, but the actual SQL inside them still
targets an older draft of the database (singular table names like
`user`, `course`, `batch`, `enrollment`, PascalCase columns) that
doesn't match `learnflow_db.sql`. So the pages will render and navigate
correctly, but any query against the database (dashboard stats,
attendance, payments, etc.) will currently error.

Fixing that means rewriting the SQL in all 13 parent files against the
real table names (e.g. `user` → `user_accounts`, `batch` → `batches`,
`enrollment` → `enrollments`, `test` → `assessments`/`exams`, etc.). I
didn't want to guess at that mapping and rush it, since a wrong
table/column mapping there is worse than being upfront that it's still
pending. Say the word and I'll do that pass next.

## Known simplifications
- `database/patch_for_existing_forms.sql` makes `courses.coordinator_id`
  and `learning_resources.module_id` nullable, because the existing
  simple "Add Course" / "Add Learning Resource" forms don't collect a
  coordinator or module yet. If you'd rather add proper dropdowns for
  those instead of leaving them nullable, that's a small follow-up.
- Teacher's "Module" form has a "Batch ID" field that's now saved into
  `modules.course_id` (the closest real column) — that's a naming
  assumption worth double-checking against what the form is actually
  meant to capture.
