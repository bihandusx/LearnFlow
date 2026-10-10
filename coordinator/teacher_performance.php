<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Teacher Performance';
$activeNav = 'teacher_performance.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Academic Monitoring
                    </p>

                    <h2>
                        Teacher Performance
                    </h2>

                    <p>
                        Review the academic performance and
                        teaching activity of teachers assigned
                        to the course.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-user-check"></i>

                </div>


            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">


                    <div class="mini-stat-icon">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>


                    <div>

                        <p>Assigned Teachers</p>

                        <h3>2</h3>

                    </div>


                </article>



                <article class="mini-stat-card">


                    <div class="mini-stat-icon">
                        <i class="fas fa-layer-group"></i>
                    </div>


                    <div>

                        <p>Modules Covered</p>

                        <h3>4</h3>

                    </div>


                </article>



                <article class="mini-stat-card">


                    <div class="mini-stat-icon">
                        <i class="fas fa-circle-check"></i>
                    </div>


                    <div>

                        <p>Active Teachers</p>

                        <h3>2</h3>

                    </div>


                </article>


            </section>



            <!-- PERFORMANCE TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">


                    <div>

                        <h2>
                            Teacher Performance Overview
                        </h2>

                        <p>
                            Review teacher activity and course
                            delivery progress.
                        </p>

                    </div>


                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Teacher ID</th>

                                <th>Teacher</th>

                                <th>Assigned Module</th>

                                <th>Module Progress</th>

                                <th>Attendance</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE TEACHER 1 -->

                            <tr>

                                <td>#T001</td>

                                <td>
                                    <strong>
                                        Teacher 1
                                    </strong>
                                </td>

                                <td>
                                    Module 1
                                </td>

                                <td>
                                    100%
                                </td>

                                <td>
                                    95%
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Active
                                    </span>

                                </td>

                                <td>

                                    <button type="button"
                                            class="btn-secondary">

                                        <i class="fas fa-eye"></i>
                                        Review

                                    </button>

                                </td>

                            </tr>



                            <!-- SAMPLE TEACHER 2 -->

                            <tr>

                                <td>#T002</td>

                                <td>
                                    <strong>
                                        Teacher 2
                                    </strong>
                                </td>

                                <td>
                                    Module 2
                                </td>

                                <td>
                                    75%
                                </td>

                                <td>
                                    90%
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Active
                                    </span>

                                </td>

                                <td>

                                    <button type="button"
                                            class="btn-secondary">

                                        <i class="fas fa-eye"></i>
                                        Review

                                    </button>

                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
