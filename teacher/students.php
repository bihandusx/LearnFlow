<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Students';
$activeNav = 'students.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Student roster</p>
                        <h2>Monitor participation and support student progress.</h2>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <p class="card-label">Enrolled learners</p>
                        <h3>Current students</h3>
                    </div>
                    <div class="table-card">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Email</th>
                                    <th>Course</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Aisha Rahman</strong></td>
                                    <td>aisha@learnflow.edu</td>
                                    <td>Database Systems</td>
                                    <td>
                                        <div class="action-group">
                                            <button class="btn btn-ghost" type="button">View</button>
                                            <button class="btn btn-secondary" type="button">Message</button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
<?php require '../includes/layout_bottom.php'; ?>
