<?php
/**
 * Structured self-registration (4-step wizard).
 *
 *   1. Account type  - Student, Parent/Guardian or Teacher applicant
 *   2. Personal      - name, contact details, date of birth / NIC (students)
 *   3. Role details  - course & guardian (student), child link (parent),
 *                      qualifications (teacher)
 *   4. Security      - password, terms, review
 *
 * The wizard is one HTML form: JavaScript only shows one step at a time and
 * checks required fields. All rules are validated again on the server here,
 * and the database work is done by RegistrationService.
 */
require_once __DIR__ . '/../includes/core/bootstrap.php';

if (Auth::check()) {
    redirect(Auth::homeFor(Auth::role()));
}

$types = ['student', 'parent', 'teacher'];
$genders = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other', 'prefer_not_to_say' => 'Prefer not to say'];
$employmentTypes = ['full_time' => 'Full time', 'part_time' => 'Part time', 'visiting' => 'Visiting lecturer'];
$courses = Db::all($conn, "SELECT course_id, course_code, course_name FROM courses WHERE status = 'active' ORDER BY course_name");
$departments = Db::all($conn, "SELECT department_id, department_name FROM departments WHERE status = 'active' ORDER BY department_name");

// Which wizard step each field lives on (used to reopen the right step on errors).
$fieldStep = [
    'account_type' => 1,
    'fullname' => 2, 'email' => 2, 'phone' => 2, 'address' => 2, 'date_of_birth' => 2, 'gender' => 2, 'nic' => 2,
    'preferred_course_id' => 3, 'guardian_name' => 3, 'guardian_phone' => 3,
    'child_registration_no' => 3, 'child_dob' => 3, 'relationship_type' => 3,
    'highest_qualification' => 3, 'specialization' => 3, 'preferred_department_id' => 3,
    'experience_years' => 3, 'employment_type' => 3, 'experience_summary' => 3, 'cv_link' => 3,
    'password' => 4, 'password_confirmation' => 4, 'agree' => 4,
];

$errors = [];
$startStep = 1;
$teacherSubmitted = null;
$type = in_array(input('account_type'), $types, true) ? input('account_type') : 'student';

if (is_post()) {
    $d = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST);
    $d['password'] = (string) ($_POST['password'] ?? '');
    $d += array_fill_keys(array_keys($fieldStep), '');

    $v = (new Validator($_POST))
        ->required('account_type', 'Account type')->in('account_type', $types, 'Account type')
        ->required('fullname', 'Full name')->max('fullname', 150, 'Full name')
        ->check($d['fullname'] === '' || preg_match("/^[\p{L} .'-]+$/u", $d['fullname']) === 1, 'fullname', 'Full name may contain letters, spaces, dots, apostrophes and hyphens only.')
        ->required('email', 'Email address')->email('email')
        ->required('phone', 'Mobile number')->phone('phone', 'Mobile number')
        ->max('address', 255, 'Address')
        ->password('password')
        ->matches('password_confirmation', 'password', 'The two passwords do not match.')
        ->check(!empty($_POST['agree']), 'agree', 'Please accept the terms and privacy notice.');

    if ($d['email'] !== '' && filter_var($d['email'], FILTER_VALIDATE_EMAIL) && RegistrationService::emailTaken($conn, $d['email'])) {
        $v->check(false, 'email', 'An account with this email already exists. Try signing in or resetting your password.');
    }

    if ($type === 'student') {
        $v->required('date_of_birth', 'Date of birth')->date('date_of_birth', 'Date of birth')
          ->in('gender', array_keys($genders), 'Gender')
          ->nic('nic')
          ->max('guardian_name', 150, 'Guardian name')->phone('guardian_phone', 'Guardian phone');

        $age = null;
        if ($d['date_of_birth'] !== '' && ($dob = DateTime::createFromFormat('Y-m-d', $d['date_of_birth']))) {
            $age = $dob->diff(new DateTime('today'))->y;
            $v->check($dob < new DateTime('today') && $age >= 10 && $age <= 80, 'date_of_birth', 'Please enter a realistic date of birth (age 10 to 80).');
        }
        if ($age !== null && $age >= 16) {
            $v->check($d['nic'] !== '', 'nic', 'NIC number is required for students aged 16 or above.');
        }
        if ($age !== null && $age < 18) {
            $v->required('guardian_name', 'Guardian name')->required('guardian_phone', 'Guardian phone');
        }
        if ($d['nic'] !== '' && RegistrationService::nicTaken($conn, $d['nic'])) {
            $v->check(false, 'nic', 'A student with this NIC is already registered.');
        }
        if ($d['preferred_course_id'] !== '') {
            $v->in('preferred_course_id', array_map('strval', array_column($courses, 'course_id')), 'Preferred course');
        }
    } elseif ($type === 'parent') {
        if ($d['child_registration_no'] !== '') {
            $v->required('child_dob', "Child's date of birth")->date('child_dob', "Child's date of birth")
              ->required('relationship_type', 'Relationship')->in('relationship_type', RegistrationService::RELATIONSHIPS, 'Relationship')
              ->check((bool) preg_match('/^[A-Za-z0-9-]{3,60}$/', $d['child_registration_no']), 'child_registration_no', 'Registration number looks invalid (e.g. LF-STU-0001).');
        }
    } else {
        $v->required('highest_qualification', 'Highest qualification')->max('highest_qualification', 255, 'Highest qualification')
          ->max('specialization', 255, 'Specialisation')
          ->numeric('experience_years', 'Years of experience', 0, 60)
          ->in('employment_type', array_keys($employmentTypes), 'Employment type')
          ->max('experience_summary', 2000, 'Experience summary')
          ->check($d['cv_link'] === '' || (filter_var($d['cv_link'], FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $d['cv_link'])), 'cv_link', 'CV link must be a valid http(s) URL.');
        if ($d['preferred_department_id'] !== '') {
            $v->in('preferred_department_id', array_map('strval', array_column($departments, 'department_id')), 'Department');
        }
    }

    if ($v->fails()) {
        $errors = $v->errors();
        $startStep = min(array_map(static fn ($f) => $fieldStep[$f] ?? 4, array_keys($errors)));
    } else {
        try {
            if ($type === 'teacher') {
                RegistrationService::registerTeacher($conn, $d);
                $teacherSubmitted = $d['fullname'];
            } else {
                $result = $type === 'student'
                    ? RegistrationService::registerStudent($conn, $d)
                    : RegistrationService::registerParent($conn, $d);

                $user = Db::one($conn, 'SELECT user_id, fullname, email, role, must_change_password FROM user_accounts WHERE user_id = ?', [$result['user_id']]);
                Auth::login($conn, $user);
                Db::exec($conn, 'UPDATE user_accounts SET last_login_at = NOW() WHERE user_id = ?', [(int) $user['user_id']]);

                if ($type === 'student') {
                    Flash::success('Welcome to LearnFlow! Your registration number is ' . $result['registration_no'] . '. Browse courses to enrol.');
                } else {
                    Flash::success('Welcome to LearnFlow! Your parent account is ready.');
                    if (!empty($result['link'])) {
                        $result['link']['ok'] ? Flash::info($result['link']['message']) : Flash::warning($result['link']['message']);
                    }
                }
                redirect(Auth::homeFor($user['role']));
            }
        } catch (Throwable $e) {
            $errors['form'] = Db::friendlyError($e, 'Registration could not be completed. Please try again.');
            $startStep = 4;
        }
    }
}

/** Escaped previous value for a field. */
$val = static fn (string $key, string $default = '') => e($_POST[$key] ?? $default);
$err = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? '<div class="field-error">' . e($errors[$key]) . '</div>' : '';
};
$cls = static fn (string $key) => isset($errors[$key]) ? ' has-error' : '';

$pageTitle = 'Create account';
$authWide = true;
$asideTitle = 'Join LearnFlow in four short steps.';
$asideText = 'Students start learning right away, parents can follow their children, and teacher applications are reviewed by the institute office.';
require __DIR__ . '/../includes/partials/auth_layout_top.php';
?>

<?php if ($teacherSubmitted !== null): ?>
    <div class="auth-header">
        <h1>Application submitted</h1>
        <p>Thank you, <?= e($teacherSubmitted) ?>. Your teacher application is now <strong>pending review</strong>.</p>
    </div>
    <div class="alert alert-info">
        <i class="fa-solid fa-hourglass-half"></i>
        <div>An administrator will verify your qualifications. You will be able to sign in once your account is approved, and a coordinator will then assign you to batches.</div>
    </div>
    <a class="btn btn-primary btn-lg btn-block" href="<?= e(url('auth/login.php')) ?>">Back to sign in</a>
<?php else: ?>

<div class="auth-header">
    <h1>Create your account</h1>
    <p>Already registered? <a href="<?= e(url('auth/login.php')) ?>">Sign in</a></p>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><div><?= e($errors['form']) ?></div></div>
<?php elseif ($errors): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i><div>Please correct the highlighted fields.</div></div>
<?php endif; ?>

<ol class="wizard-steps" id="wizardSteps">
    <li class="wizard-step" data-step-label="1"><span>1. Account type</span></li>
    <li class="wizard-step" data-step-label="2"><span>2. Personal details</span></li>
    <li class="wizard-step" data-step-label="3"><span>3. Role details</span></li>
    <li class="wizard-step" data-step-label="4"><span>4. Security &amp; review</span></li>
</ol>

<form method="post" class="auth-form" id="registerWizard" data-start-step="<?= (int) $startStep ?>" novalidate>
    <?= Csrf::field() ?>

    <!-- Step 1: account type -->
    <div class="wizard-panel" data-step="1">
        <div class="choice-grid">
            <label class="choice-card">
                <input type="radio" name="account_type" value="student" <?= $type === 'student' ? 'checked' : '' ?>>
                <i class="fa-solid fa-user-graduate"></i>
                <strong>Student</strong>
                <small>Enrol in courses, attend classes, submit work and pay fees.</small>
            </label>
            <label class="choice-card">
                <input type="radio" name="account_type" value="parent" <?= $type === 'parent' ? 'checked' : '' ?>>
                <i class="fa-solid fa-people-roof"></i>
                <strong>Parent / Guardian</strong>
                <small>Follow your child's progress, attendance, fees and meet teachers.</small>
            </label>
            <label class="choice-card">
                <input type="radio" name="account_type" value="teacher" <?= $type === 'teacher' ? 'checked' : '' ?>>
                <i class="fa-solid fa-chalkboard-user"></i>
                <strong>Teacher applicant</strong>
                <small>Apply to teach. The institute reviews your application first.</small>
            </label>
        </div>
        <p class="field-hint"><i class="fa-solid fa-circle-info"></i> Administrator and coordinator accounts are created by the institute office.</p>
        <?= $err('account_type') ?>
    </div>

    <!-- Step 2: personal details -->
    <div class="wizard-panel" data-step="2" hidden>
        <div class="form-grid">
            <div class="form-field<?= $cls('fullname') ?>">
                <label for="fullname">Full name <span class="text-danger">*</span></label>
                <input type="text" id="fullname" name="fullname" class="form-control" value="<?= $val('fullname') ?>" maxlength="150" autocomplete="name" required>
                <?= $err('fullname') ?>
            </div>
            <div class="form-field<?= $cls('email') ?>">
                <label for="email">Email address <span class="text-danger">*</span></label>
                <input type="email" id="email" name="email" class="form-control" value="<?= $val('email') ?>" maxlength="190" autocomplete="email" required>
                <?= $err('email') ?>
            </div>
            <div class="form-field<?= $cls('phone') ?>">
                <label for="phone">Mobile number <span class="text-danger">*</span></label>
                <input type="tel" id="phone" name="phone" class="form-control" value="<?= $val('phone') ?>" placeholder="07X XXX XXXX" autocomplete="tel" required>
                <?= $err('phone') ?>
            </div>
            <div class="form-field<?= $cls('address') ?>">
                <label for="address">Address</label>
                <input type="text" id="address" name="address" class="form-control" value="<?= $val('address') ?>" maxlength="255" autocomplete="street-address">
                <?= $err('address') ?>
            </div>

            <div class="form-field<?= $cls('date_of_birth') ?>" data-for="student">
                <label for="date_of_birth">Date of birth <span class="text-danger">*</span></label>
                <input type="date" id="date_of_birth" name="date_of_birth" class="form-control" value="<?= $val('date_of_birth') ?>" max="<?= date('Y-m-d') ?>" required>
                <?= $err('date_of_birth') ?>
            </div>
            <div class="form-field<?= $cls('gender') ?>" data-for="student">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" class="form-control">
                    <option value="">Select</option>
                    <?php foreach ($genders as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= ($_POST['gender'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('gender') ?>
            </div>
            <div class="form-field<?= $cls('nic') ?>" data-for="student">
                <label for="nic">NIC number</label>
                <input type="text" id="nic" name="nic" class="form-control" value="<?= $val('nic') ?>" placeholder="200012345678 or 991234567V" maxlength="12">
                <span class="field-hint"><i class="fa-solid fa-lock"></i> Required from age 16. Stored encrypted.</span>
                <?= $err('nic') ?>
            </div>
        </div>
    </div>

    <!-- Step 3: role details -->
    <div class="wizard-panel" data-step="3" hidden>
        <div data-for="student">
            <h3 class="form-section-title">Course interest &amp; guardian</h3>
            <div class="form-grid">
                <div class="form-field span-2<?= $cls('preferred_course_id') ?>">
                    <label for="preferred_course_id">Preferred course</label>
                    <select id="preferred_course_id" name="preferred_course_id" class="form-control">
                        <option value="">I will choose later</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= (int) $c['course_id'] ?>" <?= ($_POST['preferred_course_id'] ?? '') === (string) $c['course_id'] ? 'selected' : '' ?>>
                                <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="field-hint">You can enrol in batches from the Courses page after signing in.</span>
                    <?= $err('preferred_course_id') ?>
                </div>
                <div class="form-field<?= $cls('guardian_name') ?>">
                    <label for="guardian_name">Guardian name</label>
                    <input type="text" id="guardian_name" name="guardian_name" class="form-control" value="<?= $val('guardian_name') ?>" maxlength="150">
                    <span class="field-hint">Required if you are under 18.</span>
                    <?= $err('guardian_name') ?>
                </div>
                <div class="form-field<?= $cls('guardian_phone') ?>">
                    <label for="guardian_phone">Guardian phone</label>
                    <input type="tel" id="guardian_phone" name="guardian_phone" class="form-control" value="<?= $val('guardian_phone') ?>">
                    <?= $err('guardian_phone') ?>
                </div>
            </div>
        </div>

        <div data-for="parent">
            <h3 class="form-section-title">Link your child (optional)</h3>
            <p class="field-hint mb-3">Enter your child's LearnFlow registration number and date of birth. The institute office verifies the details before your account is linked. You can also do this later from <em>My Children</em>.</p>
            <div class="form-grid">
                <div class="form-field<?= $cls('child_registration_no') ?>">
                    <label for="child_registration_no">Child's registration number</label>
                    <input type="text" id="child_registration_no" name="child_registration_no" class="form-control" value="<?= $val('child_registration_no') ?>" placeholder="LF-STU-0001">
                    <?= $err('child_registration_no') ?>
                </div>
                <div class="form-field<?= $cls('child_dob') ?>">
                    <label for="child_dob">Child's date of birth</label>
                    <input type="date" id="child_dob" name="child_dob" class="form-control" value="<?= $val('child_dob') ?>" max="<?= date('Y-m-d') ?>">
                    <?= $err('child_dob') ?>
                </div>
                <div class="form-field<?= $cls('relationship_type') ?>">
                    <label for="relationship_type">Your relationship</label>
                    <select id="relationship_type" name="relationship_type" class="form-control">
                        <?php foreach (RegistrationService::RELATIONSHIPS as $rel): ?>
                            <option value="<?= e($rel) ?>" <?= ($_POST['relationship_type'] ?? '') === $rel ? 'selected' : '' ?>><?= e($rel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('relationship_type') ?>
                </div>
            </div>
        </div>

        <div data-for="teacher">
            <h3 class="form-section-title">Qualifications &amp; experience</h3>
            <div class="form-grid">
                <div class="form-field span-2<?= $cls('highest_qualification') ?>">
                    <label for="highest_qualification">Highest qualification <span class="text-danger">*</span></label>
                    <input type="text" id="highest_qualification" name="highest_qualification" class="form-control" value="<?= $val('highest_qualification') ?>" placeholder="e.g. BSc (Hons) in Computer Science" maxlength="255" required>
                    <?= $err('highest_qualification') ?>
                </div>
                <div class="form-field<?= $cls('specialization') ?>">
                    <label for="specialization">Subject specialisation</label>
                    <input type="text" id="specialization" name="specialization" class="form-control" value="<?= $val('specialization') ?>" maxlength="255">
                    <?= $err('specialization') ?>
                </div>
                <div class="form-field<?= $cls('preferred_department_id') ?>">
                    <label for="preferred_department_id">Preferred department</label>
                    <select id="preferred_department_id" name="preferred_department_id" class="form-control">
                        <option value="">Any</option>
                        <?php foreach ($departments as $dep): ?>
                            <option value="<?= (int) $dep['department_id'] ?>" <?= ($_POST['preferred_department_id'] ?? '') === (string) $dep['department_id'] ? 'selected' : '' ?>><?= e($dep['department_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('preferred_department_id') ?>
                </div>
                <div class="form-field<?= $cls('experience_years') ?>">
                    <label for="experience_years">Years of teaching experience</label>
                    <input type="number" id="experience_years" name="experience_years" class="form-control" value="<?= $val('experience_years', '0') ?>" min="0" max="60">
                    <?= $err('experience_years') ?>
                </div>
                <div class="form-field<?= $cls('employment_type') ?>">
                    <label for="employment_type">Availability</label>
                    <select id="employment_type" name="employment_type" class="form-control">
                        <?php foreach ($employmentTypes as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= ($_POST['employment_type'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('employment_type') ?>
                </div>
                <div class="form-field span-2<?= $cls('experience_summary') ?>">
                    <label for="experience_summary">Experience summary</label>
                    <textarea id="experience_summary" name="experience_summary" class="form-control" rows="3" maxlength="2000"><?= $val('experience_summary') ?></textarea>
                    <?= $err('experience_summary') ?>
                </div>
                <div class="form-field span-2<?= $cls('cv_link') ?>">
                    <label for="cv_link">CV link (Google Drive, OneDrive, LinkedIn …)</label>
                    <input type="url" id="cv_link" name="cv_link" class="form-control" value="<?= $val('cv_link') ?>" placeholder="https://">
                    <?= $err('cv_link') ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Step 4: password + review -->
    <div class="wizard-panel" data-step="4" hidden>
        <div class="form-grid">
            <div class="form-field<?= $cls('password') ?>">
                <label for="password">Password <span class="text-danger">*</span></label>
                <div class="password-field">
                    <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" required>
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                </div>
                <div class="strength-meter" data-strength-for="password"><span></span><span></span><span></span><span></span></div>
                <span class="field-hint">8+ characters with upper &amp; lower case letters and a number.</span>
                <?= $err('password') ?>
            </div>
            <div class="form-field<?= $cls('password_confirmation') ?>">
                <label for="password_confirmation">Confirm password <span class="text-danger">*</span></label>
                <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password" required>
                <?= $err('password_confirmation') ?>
            </div>
        </div>

        <h3 class="form-section-title">Review</h3>
        <dl class="review-list" id="reviewList"></dl>

        <label class="check-row<?= $cls('agree') ?>">
            <input type="checkbox" name="agree" value="1" <?= !empty($_POST['agree']) ? 'checked' : '' ?> required>
            <span>I confirm these details are correct and agree to the institute's terms and privacy notice.</span>
        </label>
        <?= $err('agree') ?>
    </div>

    <div class="wizard-actions">
        <button type="button" class="btn btn-secondary" data-wizard-prev><i class="fa-solid fa-arrow-left"></i> Back</button>
        <button type="button" class="btn btn-primary" data-wizard-next>Continue <i class="fa-solid fa-arrow-right"></i></button>
        <button type="submit" class="btn btn-primary" data-wizard-submit hidden><i class="fa-solid fa-user-plus"></i> Create account</button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('registerWizard');
    var panels = form.querySelectorAll('.wizard-panel');
    var steps = document.querySelectorAll('#wizardSteps .wizard-step');
    var prev = form.querySelector('[data-wizard-prev]');
    var next = form.querySelector('[data-wizard-next]');
    var submit = form.querySelector('[data-wizard-submit]');
    var current = parseInt(form.getAttribute('data-start-step'), 10) || 1;

    function accountType() {
        var checked = form.querySelector('input[name="account_type"]:checked');
        return checked ? checked.value : 'student';
    }

    // Show only the fields that belong to the chosen account type.
    function applyType() {
        var type = accountType();
        form.querySelectorAll('[data-for]').forEach(function (el) {
            el.hidden = el.getAttribute('data-for') !== type;
        });
        next.innerHTML = 'Continue <i class="fa-solid fa-arrow-right"></i>';
        submit.innerHTML = type === 'teacher'
            ? '<i class="fa-solid fa-paper-plane"></i> Submit application'
            : '<i class="fa-solid fa-user-plus"></i> Create account';
    }

    function show(step) {
        current = step;
        panels.forEach(function (p) { p.hidden = parseInt(p.getAttribute('data-step'), 10) !== step; });
        steps.forEach(function (s, i) {
            s.classList.toggle('active', i + 1 === step);
            s.classList.toggle('done', i + 1 < step);
        });
        prev.style.visibility = step === 1 ? 'hidden' : 'visible';
        next.hidden = step === panels.length;
        submit.hidden = step !== panels.length;
        if (step === panels.length) { buildReview(); }
    }

    // Visible required fields of the current step must be filled in.
    function stepValid() {
        var panel = form.querySelector('.wizard-panel[data-step="' + current + '"]');
        var firstBad = null;
        panel.querySelectorAll('[required]').forEach(function (field) {
            if (field.closest('[hidden]')) { return; }
            var wrap = field.closest('.form-field');
            var bad = field.type === 'checkbox' ? false : !field.value.trim();
            if (field.type === 'email' && field.value && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(field.value)) { bad = true; }
            if (wrap) { wrap.classList.toggle('has-error', bad); }
            if (bad && !firstBad) { firstBad = field; }
        });
        if (firstBad) { firstBad.focus(); }
        return !firstBad;
    }

    function buildReview() {
        var type = accountType();
        var labels = { student: 'Student', parent: 'Parent / Guardian', teacher: 'Teacher applicant' };
        var rows = [['Account type', labels[type]]];
        var fields = ['fullname', 'email', 'phone', 'address'];
        if (type === 'student') { fields = fields.concat(['date_of_birth', 'nic', 'preferred_course_id', 'guardian_name']); }
        if (type === 'parent') { fields = fields.concat(['child_registration_no', 'relationship_type']); }
        if (type === 'teacher') { fields = fields.concat(['highest_qualification', 'specialization', 'preferred_department_id', 'experience_years']); }
        fields.forEach(function (name) {
            var el = form.elements[name];
            if (!el || !el.value) { return; }
            var label = form.querySelector('label[for="' + name + '"]');
            var text = el.tagName === 'SELECT' ? el.options[el.selectedIndex].text : el.value;
            if (name === 'nic') { text = text.replace(/.(?=.{3})/g, '•'); }
            rows.push([label ? label.textContent.replace('*', '').trim() : name, text]);
        });
        var list = document.getElementById('reviewList');
        list.innerHTML = '';
        rows.forEach(function (r) {
            var dt = document.createElement('dt'); dt.textContent = r[0];
            var dd = document.createElement('dd'); dd.textContent = r[1];
            list.appendChild(dt); list.appendChild(dd);
        });
    }

    form.querySelectorAll('input[name="account_type"]').forEach(function (r) { r.addEventListener('change', applyType); });
    next.addEventListener('click', function () { if (stepValid()) { show(current + 1); } });
    prev.addEventListener('click', function () { if (current > 1) { show(current - 1); } });
    form.addEventListener('submit', function (e) {
        if (!stepValid()) { e.preventDefault(); }
    });
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && current < panels.length) {
            e.preventDefault();
            next.click();
        }
    });

    applyType();
    show(current);
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/partials/auth_layout_bottom.php'; ?>
