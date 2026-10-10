<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Institute Performance';
$activeNav = 'institute_performance.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">

                <div>

                    <p class="card-label">
                        Academic Reporting
                    </p>

                    <h2>
                        Institute Performance Overview
                    </h2>

                    <p>
                        Monitor key academic indicators to evaluate
                        the overall performance of learning activities
                        managed through LearnFlow.
                    </p>

                </div>


                <div class="page-intro-icon">
                    <i class="fas fa-chart-pie"></i>
                </div>

            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-user-graduate"></i>
                    </div>

                    <div>
                        <p>Total Students</p>
                        <h3>30</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>

                    <div>
                        <p>Course Completion</p>
                        <h3>50%</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-clipboard-check"></i>
                    </div>

                    <div>
                        <p>Average Attendance</p>
                        <h3>88%</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-users"></i>
                    </div>

                    <div>
                        <p>Student Engagement</p>
                        <h3>83%</h3>
                    </div>

                </article>


            </section>



            <!-- PERFORMANCE TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">

                    <div>

                        <h2>
                            Academic Performance Indicators
                        </h2>

                        <p>
                            Overview of key indicators used to
                            monitor academic performance.
                        </p>

                    </div>

                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Performance Indicator</th>

                                <th>Current Value</th>

                                <th>Target</th>

                                <th>Status</th>

                            </tr>

                        </thead>


                        <tbody>


                            <tr>

                                <td>
                                    <strong>
                                        Course Completion
                                    </strong>
                                </td>

                                <td>50%</td>

                                <td>100%</td>

                                <td>
                                    <span class="course-status">
                                        In Progress
                                    </span>
                                </td>

                            </tr>



                            <tr>

                                <td>
                                    <strong>
                                        Student Attendance
                                    </strong>
                                </td>

                                <td>88%</td>

                                <td>80%</td>

                                <td>
                                    <span class="course-status active-status">
                                        On Track
                                    </span>
                                </td>

                            </tr>



                            <tr>

                                <td>
                                    <strong>
                                        Student Engagement
                                    </strong>
                                </td>

                                <td>83%</td>

                                <td>75%</td>

                                <td>
                                    <span class="course-status active-status">
                                        On Track
                                    </span>
                                </td>

                            </tr>



                            <tr>

                                <td>
                                    <strong>
                                        Content Standards
                                    </strong>
                                </td>

                                <td>75%</td>

                                <td>100%</td>

                                <td>
                                    <span class="course-status">
                                        In Review
                                    </span>
                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
