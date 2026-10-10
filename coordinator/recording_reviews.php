<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Recording Reviews';
$activeNav = 'recording_reviews.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">

                <div>

                    <p class="card-label">
                        Content Quality Management
                    </p>

                    <h2>
                        Review Uploaded Recordings
                    </h2>

                    <p>
                        Review course recordings uploaded by
                        teachers before they are made available
                        to students.
                    </p>

                </div>


                <div class="page-intro-icon">
                    <i class="fas fa-video"></i>
                </div>

            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-video"></i>
                    </div>

                    <div>
                        <p>Total Recordings</p>
                        <h3>5</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>

                    <div>
                        <p>Pending Review</p>
                        <h3>2</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-circle-check"></i>
                    </div>

                    <div>
                        <p>Approved</p>
                        <h3>3</h3>
                    </div>

                </article>


            </section>



            <!-- RECORDING TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">

                    <div>

                        <h2>
                            Recording Review Overview
                        </h2>

                        <p>
                            Review recordings uploaded for
                            modules within the course.
                        </p>

                    </div>

                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Recording ID</th>

                                <th>Recording Title</th>

                                <th>Module</th>

                                <th>Teacher</th>

                                <th>Upload Date</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE RECORDING 1 -->

                            <tr>

                                <td>#R001</td>

                                <td>
                                    <strong>
                                        Introduction Lecture
                                    </strong>
                                </td>

                                <td>
                                    Module 1
                                </td>

                                <td>
                                    Teacher 1
                                </td>

                                <td>
                                    2026-09-20
                                </td>

                                <td>

                                    <span class="course-status">
                                        Pending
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



                            <!-- SAMPLE RECORDING 2 -->

                            <tr>

                                <td>#R002</td>

                                <td>
                                    <strong>
                                        Module Concepts
                                    </strong>
                                </td>

                                <td>
                                    Module 2
                                </td>

                                <td>
                                    Teacher 2
                                </td>

                                <td>
                                    2026-09-18
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Approved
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



                            <!-- SAMPLE RECORDING 3 -->

                            <tr>

                                <td>#R003</td>

                                <td>
                                    <strong>
                                        Practical Session
                                    </strong>
                                </td>

                                <td>
                                    Module 2
                                </td>

                                <td>
                                    Teacher 2
                                </td>

                                <td>
                                    2026-09-22
                                </td>

                                <td>

                                    <span class="course-status">
                                        Pending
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
