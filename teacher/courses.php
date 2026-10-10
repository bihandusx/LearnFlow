<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Courses';
$activeNav = 'courses.php';
require '../includes/layout_top.php';
?>

            <section class="page-header"><div><p class="card-label">Learning plans</p><h2>Manage your courses and program content.</h2></div><div class="page-actions"><button class="btn btn-primary"><i class="fas fa-plus"></i> Create Course</button></div></section>
            <section class="panel"><div class="panel-header"><p class="card-label">Course overview</p><h3>Active course list</h3></div><div class="table-card"><table class="table"><thead><tr><th>Course name</th><th>Description</th><th>Status</th><th>Actions</th></tr></thead><tbody><tr><td><strong>Database Systems</strong></td><td>Practical introduction to relational data design.</td><td><span class="status-pill active">Active</span></td><td><div class="action-group"><button class="btn btn-ghost">Edit</button><button class="btn btn-secondary">Delete</button></div></td></tr><tr><td><strong>Software Engineering</strong></td><td>Collaborative project-based development module.</td><td><span class="status-pill">Draft</span></td><td><div class="action-group"><button class="btn btn-ghost">Edit</button><button class="btn btn-secondary">Delete</button></div></td></tr></tbody></table></div></section>
<?php require '../includes/layout_bottom.php'; ?>
