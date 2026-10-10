<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Assignments';
$activeNav = 'assignments.php';
require '../includes/layout_top.php';
?>

            <section class="page-header"><div><p class="card-label">Assessment center</p><h2>Create assignments and review submissions.</h2></div></section>
            <div class="panel-grid">
                <article class="panel">
                    <div class="panel-header"><p class="card-label">Create assignment</p><h3>New task</h3></div>
                    <form class="form-grid">
                        <div class="form-field"><label>Title</label><input type="text" value="Research Paper Review"></div>
                        <div class="form-field"><label>Course</label><input type="text" value="Database Systems"></div>
                        <div class="form-field full-width"><label>Instructions</label><textarea rows="4">Evaluate the provided paper and submit a structured review with references.</textarea></div>
                        <div class="form-field"><label>Due date</label><input type="text" value="12 Aug 2026"></div>
                    </form>
                </article>
                <article class="panel">
                    <div class="panel-header"><p class="card-label">Submission review</p><h3>Recent submissions</h3></div>
                    <div class="table-card"><table class="table"><thead><tr><th>Student</th><th>Status</th><th>Action</th></tr></thead><tbody><tr><td><strong>Daniel Ortiz</strong></td><td><span class="status-pill">Pending</span></td><td><div class="action-group"><button class="btn btn-ghost">Grade</button><button class="btn btn-secondary">Feedback</button></div></td></tr><tr><td><strong>Nadia Lopez</strong></td><td><span class="status-pill active">Reviewed</span></td><td><div class="action-group"><button class="btn btn-ghost">Grade</button><button class="btn btn-secondary">Feedback</button></div></td></tr></tbody></table></div>
                </article>
            </div>
<?php require '../includes/layout_bottom.php'; ?>
