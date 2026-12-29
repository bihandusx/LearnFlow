# LearnFlow — Test Results

| | |
|---|---|
| Test cycle | Final regression, 10 Oct 2026 |
| Build | `main` after the re-architecture (core layer, five portals, demo payments, meetings, emergency contacts, security hardening) |
| Environment | Docker: PHP 8.2.34 + Apache, MySQL 8.0.46; database freshly created from `learnflow_db.sql` + `seed_data.sql` |
| Browser (manual cases) | Chromium (Cursor built-in browser), 860 px and 1440 px wide |
| Raw output | [`results/`](results/) — `lint.txt`, `phpunit.txt`, `smoke.txt`, `workflows.txt` |

## 1. Summary

| Suite | Checks | Passed | Failed |
|---|---|---|---|
| Syntax check (`php -l`) | 191 files | 191 | 0 |
| Unit tests (PHPUnit) | 47 tests / 137 assertions | 47 | 0 |
| Page smoke test | 175 checks (7 accounts, every sidebar and detail page, access control, private paths, headers) | 175 | 0 |
| Workflow test | 56 checks (registration → payment, approvals, meetings, emergency contact, messages, passwords, sessions) | 56 | 0 |
| Manual UI cases | 7 | 7 | 0 |
| **Test cases (test-cases.md)** | **74** | **74** | **0** |

Exit criteria met: all suites pass, no open Critical/High defects.

## 2. Results per test case

Evidence names the check printed by the automated script (search for it in
the matching file under `results/`).

### Authentication and sessions

| ID | Result | Evidence |
|---|---|---|
| TC-AUTH-01 | Pass | smoke: `login as …` for 7 accounts |
| TC-AUTH-02 | Pass | smoke: `guest -> */dashboard.php redirects to login` (5) |
| TC-AUTH-03 | Pass | smoke: `login POST without CSRF token is rejected (403)` |
| TC-AUTH-04 | Pass | workflows: `account locked after 5 failed attempts` |
| TC-AUTH-05 | Pass | phpunit: Rate Limiter › Locked account is locked from any ip |
| TC-AUTH-06 | Pass | phpunit: Rate Limiter › Shared ip is only locked after the higher ip limit |
| TC-AUTH-07 | Pass | phpunit: Rate Limiter › Successful login clears failures |
| TC-AUTH-08 | Pass | phpunit: Rate Limiter › Password reset requests do not lock login |
| TC-AUTH-09 | Pass | workflows: `forgot password issues a reset link`, `only the SHA-256 hash of the token is stored` |
| TC-AUTH-10 | Pass | workflows: `student signs in with the new password`, `old password no longer works` |
| TC-AUTH-11 | Pass | workflows: `a reset link works only once` |
| TC-AUTH-12 | Pass | workflows: `temporary password sends the student to Change Password` (+2) |
| TC-AUTH-13 | Pass | workflows: `idle timeout (30 min) signs the user out` |
| TC-AUTH-14 | Pass | workflows: `absolute timeout (8 h) signs the user out` |
| TC-AUTH-15 | Pass | workflows: `GET logout only shows a confirmation`, `POST logout ends the session` |
| TC-AUTH-16 | Pass | phpunit: Helpers › Intended url only allows the users own portal |
| TC-AUTH-17 | Pass | workflows: `pending teacher cannot sign in` |
| TC-AUTH-18 | Pass | smoke: `session cookie is HttpOnly + SameSite=Lax` |

### Registration

| ID | Result | Evidence |
|---|---|---|
| TC-REG-01 | Pass | workflows: `NIC required for a 26-year-old student`, `wizard reopens step 2` |
| TC-REG-02 | Pass | workflows: `guardian details required for a student under 18` |
| TC-REG-03 | Pass | workflows: `weak password rejected`; phpunit: Validator › Password policy |
| TC-REG-04 | Pass | workflows: `student registers and is signed in`, `registration number issued (LF-STU-0011)` |
| TC-REG-05 | Pass | workflows: `password stored as bcrypt hash` |
| TC-REG-06 | Pass | workflows: `duplicate e-mail rejected` |
| TC-REG-07 | Pass | workflows: `teacher application submitted`, `teacher account is pending` |
| TC-REG-08 | Pass | workflows: `link request created with matching DOB`, `child not visible before approval` |
| TC-REG-09 | Pass | phpunit: Validator (13 tests) |

### Approvals, access control, pages

| ID | Result | Evidence |
|---|---|---|
| TC-APR-01 | Pass | smoke: `finance officer gets 403 on …` (3); workflows: `finance officer cannot open the approval queue` |
| TC-APR-02 | Pass | workflows: `rejection without a note is refused` |
| TC-APR-03 | Pass | workflows: `registrar approves the teacher`, `approved teacher can sign in` |
| TC-APR-04 | Pass | workflows: `registrar approves the link` |
| TC-ACC-01 | Pass | smoke: `cannot open …/dashboard.php` (28 checks) |
| TC-ACC-02 | Pass | smoke + workflows: `another student cannot open the receipt (HTTP 404)` |
| TC-ACC-03 | Pass | smoke: `ayesha.g@… cannot open payments/receipt.php?payment_id=1` |
| TC-ACC-04 | Pass | workflows: `another student cannot pay someone else's enrolment (HTTP 302)` |
| TC-ACC-05 | Pass | workflows: `cannot request a teacher who does not teach the child` |
| TC-ACC-06 | Pass | workflows: `another teacher cannot change the meeting` |
| TC-PG-01 … 07 | Pass | smoke: every page per account returns 200 with no PHP warning/notice/fatal (111 page checks) |

### Payments, parent features, security

| ID | Result | Evidence |
|---|---|---|
| TC-PAY-01 | Pass | workflows: `paid course enrolment goes to checkout`, `enrolment is Pending before payment` |
| TC-PAY-02 | Pass | workflows: `invalid card number (Luhn) rejected`; phpunit: Luhn check |
| TC-PAY-03 | Pass | workflows: `instalment below the minimum rejected` |
| TC-PAY-04 | Pass | workflows: `demo payment accepted, receipt shown`, `enrolment activated after payment`, `receipt has an LF-R number` |
| TC-PAY-05 | Pass | workflows: `only the last 4 card digits stored` |
| TC-PAY-06 | Pass | workflows: `instalment amount recorded` |
| TC-MTG-01 | Pass | workflows: `meeting in the past rejected` |
| TC-MTG-02 | Pass | workflows: `parent requests a meeting with the child's teacher` |
| TC-MTG-03 | Pass | workflows: `teacher confirms the meeting` |
| TC-MTG-04 | Pass | workflows: `parent is notified` |
| TC-EMC-01 | Pass | workflows: `medical details encrypted in the database` |
| TC-EMC-02 | Pass | workflows: `missing contact name rejected` |
| TC-EMC-03 | Pass | phpunit: Crypto (8 tests incl. tampered ciphertext) |
| TC-EMC-04 | Pass | phpunit: Crypto › Encrypted length fits the family doctor column |
| TC-MSG-01 | Pass | workflows: `parent sends a message to the teacher` |
| TC-MSG-02 | Pass | workflows: `teacher sees it in the inbox` |
| TC-SEC-01 | Pass | workflows: `POST without CSRF token rejected (403)`, `... and nothing was saved` |
| TC-SEC-02 | Pass | phpunit: Csrf (5 tests) |
| TC-SEC-03 | Pass | smoke: `private path blocked: …` (10) |
| TC-SEC-04 | Pass | smoke: `security header sent: …` (4) |
| TC-SEC-05 | Pass | phpunit: Db Error Message (5 tests, incl. real MySQL SIGNAL and unknown column) |
| TC-SEC-06 | Pass | phpunit: Helpers › Escape blocks html injection |
| TC-SEC-07 | Pass | phpunit: Helpers › Inline safe mime |

### User interface (manual)

| ID | Result | Observation |
|---|---|---|
| TC-UI-01 | Pass | Parent portal: Academics / Communication / Finance / Family / Account groups expand and collapse; open groups remembered after navigation |
| TC-UI-02 | Pass | At 860 px the ☰ button opens the drawer over a dimmed page; ✕ closes it |
| TC-UI-03 | Pass | Moon icon switches to the dark theme; `localStorage['lf-theme']` stores the choice; switching back restores light |
| TC-UI-04 | Pass | At 1440 px the sidebar is permanently visible next to the page header card |
| TC-UI-05 | Pass | Dashboard, meetings and receipt use the same primary blue (#1e52b5), cards, badges, buttons and Font Awesome icons; all portals share one layout and stylesheet set |
| TC-UI-06 | Pass | "Cancel request" opens the styled *Are you sure?* modal; *Cancel* closes it and the request stays open |
| TC-UI-07 | Pass | Print media: sidebar, top bar and buttons hidden (`display:none`), receipt card printed |

## 3. Defects found and fixed during testing

| # | Severity | Defect | Fix | Re-test |
|---|---|---|---|---|
| D-01 | High | The whole IP address was locked after 5 failures, so one student mistyping could block a computer lab (and every user on `localhost`) | Separate limits: 5 per account, 20 per IP; password-reset requests counted separately | TC-AUTH-04…08 Pass |
| D-02 | High | Pages caught `RuntimeException` and printed its message; `mysqli_sql_exception` is a `RuntimeException`, so raw SQL errors could reach users | `Db::userMessage()` used in 25 pages: rule messages shown, SQL errors logged and replaced | TC-SEC-05 Pass |
| D-03 | High | Teacher/coordinator file viewers sent every uploaded file inline, so an uploaded HTML/SVG file could run script in the site | `inline_safe_mime()`: only PDF/images/video/audio/text inline, everything else downloads | TC-SEC-07 Pass |
| D-04 | High | `tests/`, `tools/`, `docs/`, `docker/`, `vendor/` and `.git/` were reachable over HTTP | Deny rules in `.htaccess` (root + folders) | TC-SEC-03 Pass |
| D-05 | Medium | Expired/invalid CSRF token produced HTTP 500 (Apache does not know status 419) | `abort(419)` now sends 403 with the "page expired" message | TC-AUTH-03, TC-SEC-01 Pass |
| D-06 | Medium | `family_doctor_contact` was `VARCHAR(255)`; encrypted text longer than ~158 characters did not fit | Column widened to `VARCHAR(512)` (schema + migration 002), form limit 300 characters | TC-EMC-04 Pass |
| D-07 | Medium | Older triggers (assessments, discussions, resources, class sessions) only accepted teachers in `teacher_courses`, not batch assignments | Trigger on `batch_teachers` keeps `teacher_courses` in step (schema + migration 002) | TC-PG-05, workflows Pass |
| D-08 | Medium | 7 POST forms (approvals, meetings inbox, child switcher) relied on JavaScript to add the CSRF token | `Csrf::field()` rendered server-side in every POST form | TC-SEC-01 Pass |
| D-09 | Low | Status badges called with a tone name (`danger`) showed grey | `status_badge()` accepts tone names | TC-UI-05 Pass |
| D-10 | Low | Some student pages printed "LKR LKR 1,000" after the currency helper changed | Separate `amount()` helper for number-only output | TC-PG-06 Pass |
| D-11 | Low | `nosniff` header sent twice | `.htaccess` uses `Header set` | TC-SEC-04 Pass |

## 4. Known limitations (accepted)

- **Payments are simulated** (university project): no gateway, no real money;
  card numbers are only checked with the Luhn algorithm and only the last
  4 digits are stored.
- **E-mail is not sent**: in non-production mode the password-reset link is
  shown on screen.
- **Seeded medical notes**: a few seed rows are plain text; they are read
  normally and encrypted the next time a parent saves them. New data is always
  encrypted.
- **Session timeouts** were tested by moving the session timestamps back
  (equivalent to waiting 30 minutes / 8 hours).
- Manual UI checks used one browser engine (Chromium); other browsers were
  not part of this cycle.
