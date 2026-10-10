<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Attendance';
$activeNav = 'attendance.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Attendance tracking</p>
                        <h2>Mark today's attendance quickly and clearly.</h2>
                    </div>
                    <div class="page-actions">
                        <button class="btn btn-primary" type="button">Save Attendance</button>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <p class="card-label">Session roster</p>
                        <h3>Database Systems • 09:00</h3>
                    </div>
                    <div class="table-card">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Status</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Aisha Rahman</strong></td>
                                    <td>
                                        <div class="segmented-control">
                                            <button class="chip active" type="button">Present</button>
                                            <button class="chip" type="button">Absent</button>
                                        </div>
                                    </td>
                                    <td>On time</td>
                                </tr>
                                <tr>
                                    <td><strong>David Kim</strong></td>
                                    <td>
                                        <div class="segmented-control">
                                            <button class="chip" type="button">Present</button>
                                            <button class="chip active" type="button">Absent</button>
                                        </div>
                                    </td>
                                    <td>Excused</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
<?php require '../includes/layout_bottom.php'; ?>
