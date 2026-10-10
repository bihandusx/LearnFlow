<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Profile';
$activeNav = 'profile.php';
require '../includes/layout_top.php';
?>

            <section class="page-header"><div><p class="card-label">Account management</p><h2>Keep your teaching profile accurate and up to date.</h2></div><div class="page-actions"><button class="btn btn-primary">Update Profile</button></div></section>
            <div class="panel-grid">
                <article class="panel profile-card">
                    <div class="profile-photo"><div class="avatar-large"><i class="fas fa-user"></i></div><div><h3>Dr. Amelia Chen</h3><p>Senior Lecturer • Computer Science</p></div></div>
                    <div class="profile-meta"><div><span class="meta-label">Department</span><strong>School of Computing</strong></div><div><span class="meta-label">Experience</span><strong>12 years</strong></div><div><span class="meta-label">Office Hours</span><strong>Mon–Thu, 2:00 PM</strong></div></div>
                </article>
                <article class="panel">
                    <div class="panel-header"><p class="card-label">Personal details</p><h3>Profile information</h3></div>
                    <form class="form-grid">
                        <div class="form-field"><label>Name</label><input type="text" value="Dr. Amelia Chen"></div>
                        <div class="form-field"><label>Email</label><input type="email" value="amelia.chen@learnflow.edu"></div>
                        <div class="form-field"><label>Phone</label><input type="tel" value="+1 555 0148"></div>
                        <div class="form-field"><label>Department</label><input type="text" value="Computer Science"></div>
                        <div class="form-field full-width"><label>Teaching Information</label><textarea rows="4">Advanced databases, systems design, and research supervision.</textarea></div>
                        <div class="form-field full-width"><label>Qualifications</label><textarea rows="4">PhD in Computer Science, MSc in Software Engineering, Certified Teaching Professional.</textarea></div>
                    </form>
                </article>
            </div>
<?php require '../includes/layout_bottom.php'; ?>
