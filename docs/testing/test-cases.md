# LearnFlow — Test Cases

**Method** column:
**U** = PHPUnit (`tests/unit`), **S** = page smoke test (`tests/smoke/run.php`),
**W** = workflow test (`tests/smoke/workflows.php`), **M** = manual in the browser.
Automated cases print the quoted check name, so each one can be traced in the
test output. Results are recorded in [test-results.md](test-results.md).

Demo password for every seeded account: `Password@123`.

## 1. Authentication and sessions

| ID | Scenario | Steps / data | Expected result | Method |
|---|---|---|---|---|
| TC-AUTH-01 | Login lands in the user's own portal | Sign in as each of the 7 demo accounts | Admin → `admin/dashboard.php`, Coordinator → `coordinator/…`, etc. (role comes from the database, no role tabs) | S |
| TC-AUTH-02 | Guest cannot open a portal | Open each `*/dashboard.php` without signing in | Redirect to `auth/login.php` | S |
| TC-AUTH-03 | Login form requires CSRF token | POST to login without `csrf_token` | HTTP 403, not logged in | S |
| TC-AUTH-04 | Account lockout | 5 wrong passwords, then the correct one | 6th attempt refused ("account locked after 5 failed attempts") | W |
| TC-AUTH-05 | Account locked from every IP | 5 failures from 5 different IPs | Account locked | U |
| TC-AUTH-06 | Shared lab IP is not locked too early | 19 failures from one IP for different accounts, then a new account | New account can still try; after the 20th failure the IP is locked | U |
| TC-AUTH-07 | Successful login clears failures | 3 failures, then success | Failure count back to 0 | U |
| TC-AUTH-08 | Password-reset requests do not lock login | 6 reset requests for one e-mail | Reset is rate-limited, login still allowed | U |
| TC-AUTH-09 | Forgot password | Submit e-mail on `forgot_password.php` | Reset link shown (demo mode); only the SHA-256 hash of the token is stored | W |
| TC-AUTH-10 | Reset password | Open link, set `NewPassw0rd!` | New password works, old one fails | W |
| TC-AUTH-11 | Reset link is single-use | Reuse the same link | Second reset has no effect | W |
| TC-AUTH-12 | Temporary password forces change | Registrar issues a temporary password; student signs in with it | Sent to Change Password; other pages blocked until changed; then portal opens | W |
| TC-AUTH-13 | Idle timeout | Session idle for 31 minutes | Next request redirects to login | W |
| TC-AUTH-14 | Absolute timeout | Session older than 8 hours | Next request redirects to login | W |
| TC-AUTH-15 | Logout requires POST | GET `auth/logout.php`, then POST with CSRF | GET only shows a confirmation; POST ends the session | W |
| TC-AUTH-16 | No open redirect after login | `_intended` set to another portal, `https://evil…` or `//evil…` | User goes to own dashboard; only own-portal URLs are honoured | U |
| TC-AUTH-17 | Pending teacher cannot sign in | Teacher applicant signs in before approval | Login refused | W |
| TC-AUTH-18 | Session cookie flags | Inspect `Set-Cookie` | `HttpOnly`, `SameSite=Lax` (and `Secure` on HTTPS) | S |

## 2. Registration (4-step wizard)

| ID | Scenario | Steps / data | Expected result | Method |
|---|---|---|---|---|
| TC-REG-01 | NIC required from age 16 | Student, DOB 2000-01-01, NIC empty | Error "NIC number is required…"; wizard reopens step 2 | W |
| TC-REG-02 | Guardian required under 18 | Student aged 15, no guardian | Error "Guardian name is required" | W |
| TC-REG-03 | Password policy | Password `weak` | Error "Password must be at least 8 characters" | W, U |
| TC-REG-04 | Student registration | Valid student data | Signed in automatically, registration number `LF-STU-####` issued | W |
| TC-REG-05 | Password hashing | Inspect `user_accounts.password` | bcrypt hash (`$2y$…`), never plain text | W |
| TC-REG-06 | Duplicate e-mail | Register again with the same e-mail | "An account with this email already exists" | W |
| TC-REG-07 | Teacher application | Teacher with qualification details | "Application submitted"; account status `pending` | W |
| TC-REG-08 | Parent with child link | Parent enters child's registration no. + DOB | Signed in; link request created with "DOB matches"; child hidden until approved | W |
| TC-REG-09 | Field validation rules | Phone, NIC (old/new), dates, times, numbers, options | Invalid formats rejected, valid accepted (e.g. 2023-02-29 rejected) | U |

## 3. Approvals and admin levels

| ID | Scenario | Steps / data | Expected result | Method |
|---|---|---|---|---|
| TC-APR-01 | Finance officer cannot approve | Finance officer opens Approvals, Students, Admin Staff | HTTP 403 | S, W |
| TC-APR-02 | Rejection needs a reason | Registrar rejects a teacher with an empty note | Refused; teacher stays pending | W |
| TC-APR-03 | Approve teacher | Registrar approves | Account `active`; teacher can sign in | W |
| TC-APR-04 | Approve parent link | Registrar approves the link request | Child appears for the parent (`parent_student` row) | W |

## 4. Access control and ownership

| ID | Scenario | Steps / data | Expected result | Method |
|---|---|---|---|---|
| TC-ACC-01 | Role isolation | Each signed-in role opens the other four dashboards | Redirected back to own dashboard | S |
| TC-ACC-02 | Receipt of another student | Kavindi opens Alice's receipt | Refused (404) | S, W |
| TC-ACC-03 | Parent without linked child | Ayesha opens a receipt | Refused | S |
| TC-ACC-04 | Paying someone else's enrolment | Another student opens the checkout link | Refused (redirect) | W |
| TC-ACC-05 | Meeting with unrelated teacher | Parent requests a teacher who does not teach the child | Request not created | W |
| TC-ACC-06 | Another teacher changes a meeting | Teacher who is not the recipient posts "complete" | Status unchanged | W |

## 5. Portal pages (every sidebar item)

| ID | Scenario | Expected result | Method |
|---|---|---|---|
| TC-PG-01 | Super admin: all admin pages + add/edit forms + receipt | HTTP 200, no PHP warning/notice/fatal | S |
| TC-PG-02 | Registrar: people, approvals, academics pages | HTTP 200, no PHP errors | S |
| TC-PG-03 | Finance officer: payments, outstanding fees | HTTP 200, no PHP errors | S |
| TC-PG-04 | Coordinator: all pages + course details | HTTP 200, no PHP errors | S |
| TC-PG-05 | Teacher: all pages + student details, module forms | HTTP 200, no PHP errors | S |
| TC-PG-06 | Student: all pages + course/assignment/discussion details, receipt | HTTP 200, no PHP errors | S |
| TC-PG-07 | Parent: all pages + receipt of own child | HTTP 200, no PHP errors | S |

## 6. Enrolment and demo payment

| ID | Scenario | Steps / data | Expected result | Method |
|---|---|---|---|---|
| TC-PAY-01 | Paid course enrolment | Student enrols in Python (LKR 16,000) | Enrolment `Pending`, redirected to checkout | W |
| TC-PAY-02 | Invalid card | Card `4242 4242 4242 4241` (fails Luhn) | Rejected, enrolment still Pending | W, U |
| TC-PAY-03 | Instalment below minimum | Amount LKR 500 | "Amount must be between…" | W |
| TC-PAY-04 | Successful demo payment | Amount LKR 5,000, card `4242…4242` | Receipt `LF-R-####` shown; enrolment `Active` | W |
| TC-PAY-05 | Card data minimised | Inspect `payments` | Only `card_last4 = 4242` stored | W |
| TC-PAY-06 | Instalment recorded | Inspect `payments.amount` | 5000.00; remaining balance stays outstanding | W |

## 7. Parent features

| ID | Scenario | Steps / data | Expected result | Method |
|---|---|---|---|---|
| TC-MTG-01 | Meeting in the past | Preferred date yesterday | Not created | W |
| TC-MTG-02 | Request a meeting | Kamal → Saman (Alice's teacher), online, in 3 days | Request `pending` | W |
| TC-MTG-03 | Teacher confirms | Saman confirms with a meeting link | Status `confirmed` | W |
| TC-MTG-04 | Parent notified | Check parent's notifications | "Meeting confirmed" notification | W |
| TC-EMC-01 | Save emergency contact | Parent saves contacts + allergies + doctor | Saved; medical fields stored as `enc:v1:…` (no plain text in DB) | W |
| TC-EMC-02 | Emergency contact validation | Empty contact name, phone `abc` | "Contact name is required" | W |
| TC-EMC-03 | Encryption correctness | Round trip, Unicode, fresh IV, tampered data | Decrypts correctly; tampering returns null | U |
| TC-EMC-04 | Encrypted value fits column | 350-byte doctor details | Encrypted length ≤ 512 | U |
| TC-MSG-01 | Message a teacher | Kamal → Saman | Message stored | W |
| TC-MSG-02 | Teacher inbox | Saman opens inbox | Subject listed | W |

## 8. Security

| ID | Scenario | Expected result | Method |
|---|---|---|---|
| TC-SEC-01 | State-changing POST without CSRF token | HTTP 403 and nothing saved | W |
| TC-SEC-02 | CSRF token rules | 64-hex token per session; wrong/empty token invalid; GET not checked | U |
| TC-SEC-03 | Private folders and files | `.git`, `config`, `includes`, `database`, `storage`, `uploads`, `tests`, `vendor`, `docker-compose.yml`, `README.md` → 403 | S |
| TC-SEC-04 | Security headers | CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy` | S |
| TC-SEC-05 | Database errors hidden | Unknown-column error shows a generic message; trigger rule text is shown | U |
| TC-SEC-06 | Output escaping | `<script>` printed as text | U |
| TC-SEC-07 | Uploaded HTML/SVG never rendered inline | Only PDF/images/video/audio/text inline | U |

## 9. User interface (manual)

| ID | Scenario | Steps | Expected result | Method |
|---|---|---|---|---|
| TC-UI-01 | Grouped sidebar | Open any portal | Menu grouped (e.g. Academics, Communication, Finance, Family, Account); groups expand/collapse; open state remembered | M |
| TC-UI-02 | Mobile drawer | Width < 1024 px, tap ☰ | Sidebar slides in over a dimmed page; ✕ closes it | M |
| TC-UI-03 | Dark mode | Click the moon icon, reload | Dark theme applied and remembered (`localStorage lf-theme`) | M |
| TC-UI-04 | Desktop layout | Width 1440 px | Sidebar always visible, page header card with portal label | M |
| TC-UI-05 | Consistent theme | Visit several portals | Same colours (#1e52b5 primary), cards, buttons, badges and icons | M |
| TC-UI-06 | Confirm dialog | Delete/suspend action | Styled "Are you sure?" modal, action only after confirming | M |
| TC-UI-07 | Printable receipt | Open a receipt, Print | Sidebar and buttons hidden in print preview | M |
