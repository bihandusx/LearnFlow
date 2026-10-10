<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Announcements';
$activeNav = 'announcements.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Communication Management
                    </p>

                    <h2>
                        Announcements
                    </h2>

                    <p>
                        Publish and manage academic announcements
                        related to the course.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-bullhorn"></i>

                </div>


            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-bullhorn"></i>

                    </div>


                    <div>

                        <p>Total Announcements</p>

                        <h3>2</h3>

                    </div>


                </article>



                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-circle-check"></i>

                    </div>


                    <div>

                        <p>Published</p>

                        <h3>2</h3>

                    </div>


                </article>


            </section>



            <!-- ANNOUNCEMENT TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">


                    <div>

                        <h2>
                            Announcement Overview
                        </h2>

                        <p>
                            View academic announcements published
                            for students and teachers.
                        </p>

                    </div>
<br>

                    <button type="button"
                            class="btn-primary">

                        <i class="fas fa-plus"></i>
                        Add Announcement

                    </button>


                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Announcement ID</th>

                                <th>Title</th>

                                <th>Audience</th>

                                <th>Published Date</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE ANNOUNCEMENT 1 -->

                            <tr>

                                <td>#A001</td>

                                <td>

                                    <strong>
                                        Examination Schedule Released
                                    </strong>

                                </td>

                                <td>
                                    Students
                                </td>

                                <td>
                                    2026-09-20
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Published
                                    </span>

                                </td>

                                <td>

                                    <button type="button"
                                            class="btn-secondary">

                                        <i class="fas fa-eye"></i>
                                        View

                                    </button>

                                </td>

                            </tr>



                            <!-- SAMPLE ANNOUNCEMENT 2 -->

                            <tr>

                                <td>#A002</td>

                                <td>

                                    <strong>
                                        New Learning Materials Available
                                    </strong>

                                </td>

                                <td>
                                    Students
                                </td>

                                <td>
                                    2026-09-22
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Published
                                    </span>

                                </td>

                                <td>

                                    <button type="button"
                                            class="btn-secondary">

                                        <i class="fas fa-eye"></i>
                                        View

                                    </button>

                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
