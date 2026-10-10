<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Examination Schedules';
$activeNav = 'exam_schedules.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Academic Planning
                    </p>

                    <h2>
                        Examination Schedules
                    </h2>

                    <p>
                        Plan and manage examination schedules
                        for courses in LearnFlow.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-file-alt"></i>

                </div>


            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-file-lines"></i>

                    </div>


                    <div>

                        <p>Total Examinations</p>

                        <h3>2</h3>

                    </div>


                </article>



                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-clock"></i>

                    </div>


                    <div>

                        <p>Upcoming Examinations</p>

                        <h3>2</h3>

                    </div>


                </article>


            </section>



            <!-- EXAMINATION TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">


                    <div>

                        <h2>
                            Examination Schedule Overview
                        </h2>

                        <p>
                            View and manage scheduled examinations.
                        </p>

                    </div>

<br>
                    <button type="button"
                            class="btn-primary">

                        <i class="fas fa-plus"></i>
                        Add Examination

                    </button>


                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Exam ID</th>

                                <th>Course</th>

                                <th>Examination</th>

                                <th>Date</th>

                                <th>Time</th>

                                <th>Venue</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE EXAM 1 -->

                            <tr>

                                <td>#E001</td>

                                <td>
                                    Object Oriented Programming
                                </td>

                                <td>
                                    Final Examination
                                </td>

                                <td>
                                    2026-10-10
                                </td>

                                <td>
                                    09:00 AM
                                </td>

                                <td>
                                    Hall A
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Scheduled
                                    </span>

                                </td>

                                <td>

                                    <button type="button"
                                            class="btn-secondary">
                                        View
                                    </button>

                                </td>

                            </tr>



                            <!-- SAMPLE EXAM 2 -->

                            <tr>

                                <td>#E002</td>

                                <td>
                                    Database Systems
                                </td>

                                <td>
                                    Final Examination
                                </td>

                                <td>
                                    2026-10-14
                                </td>

                                <td>
                                    01:00 PM
                                </td>

                                <td>
                                    Hall B
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Scheduled
                                    </span>

                                </td>

                                <td>

                                    <button type="button"
                                            class="btn-secondary">
                                        View
                                    </button>

                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
