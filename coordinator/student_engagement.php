<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Student Engagement';
$activeNav = 'student_engagement.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Academic Monitoring
                    </p>

                    <h2>
                        Student Engagement
                    </h2>

                    <p>
                        Monitor how actively students participate
                        and engage with learning activities in
                        the course.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-users"></i>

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
                        <i class="fas fa-user-check"></i>
                    </div>

                    <div>
                        <p>Active Students</p>
                        <h3>25</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>

                    <div>
                        <p>Average Engagement</p>
                        <h3>83%</h3>
                    </div>

                </article>


            </section>



            <!-- ENGAGEMENT TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">

                    <div>

                        <h2>
                            Student Engagement Overview
                        </h2>

                        <p>
                            Review student participation and
                            learning activity within the course.
                        </p>

                    </div>

                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Attendance</th>
                                <th>Learning Activities</th>
                                <th>Engagement Level</th>
                                <th>Status</th>
                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE STUDENT 1 -->

                            <tr>

                                <td>#S001</td>

                                <td>
                                    <strong>Student 1</strong>
                                </td>

                                <td>95%</td>

                                <td>18 / 20</td>

                                <td>
                                    <strong>90%</strong>
                                </td>

                                <td>
                                    <span class="course-status active-status">
                                        High
                                    </span>
                                </td>

                            </tr>



                            <!-- SAMPLE STUDENT 2 -->

                            <tr>

                                <td>#S002</td>

                                <td>
                                    <strong>Student 2</strong>
                                </td>

                                <td>85%</td>

                                <td>15 / 20</td>

                                <td>
                                    <strong>80%</strong>
                                </td>

                                <td>
                                    <span class="course-status active-status">
                                        Good
                                    </span>
                                </td>

                            </tr>



                            <!-- SAMPLE STUDENT 3 -->

                            <tr>

                                <td>#S003</td>

                                <td>
                                    <strong>Student 3</strong>
                                </td>

                                <td>70%</td>

                                <td>11 / 20</td>

                                <td>
                                    <strong>65%</strong>
                                </td>

                                <td>
                                    <span class="course-status">
                                        Moderate
                                    </span>
                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
