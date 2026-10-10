<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Content Standards';
$activeNav = 'content_standards.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">

                <div>

                    <p class="card-label">
                        Content Quality Management
                    </p>

                    <h2>
                        Course Content Standards
                    </h2>

                    <p>
                        Review course modules and learning
                        materials to ensure academic content
                        standards are maintained.
                    </p>

                </div>


                <div class="page-intro-icon">
                    <i class="fas fa-check-circle"></i>
                </div>

            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-layer-group"></i>
                    </div>

                    <div>
                        <p>Total Modules</p>
                        <h3>4</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-circle-check"></i>
                    </div>

                    <div>
                        <p>Standards Met</p>
                        <h3>3</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>

                    <div>
                        <p>Pending Review</p>
                        <h3>1</h3>
                    </div>

                </article>


            </section>



            <!-- CONTENT STANDARD TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">

                    <div>

                        <h2>
                            Content Quality Overview
                        </h2>

                        <p>
                            Monitor whether course content meets
                            the required academic standards.
                        </p>

                    </div>

                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Module</th>

                                <th>Learning Materials</th>

                                <th>Learning Objectives</th>

                                <th>Content Accuracy</th>

                                <th>Overall Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE MODULE 1 -->

                            <tr>

                                <td>
                                    <strong>Module 1</strong>
                                </td>

                                <td>
                                    Available
                                </td>

                                <td>
                                    Defined
                                </td>

                                <td>
                                    Reviewed
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Standards Met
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



                            <!-- SAMPLE MODULE 2 -->

                            <tr>

                                <td>
                                    <strong>Module 2</strong>
                                </td>

                                <td>
                                    Available
                                </td>

                                <td>
                                    Defined
                                </td>

                                <td>
                                    Reviewed
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Standards Met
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



                            <!-- SAMPLE MODULE 3 -->

                            <tr>

                                <td>
                                    <strong>Module 3</strong>
                                </td>

                                <td>
                                    Available
                                </td>

                                <td>
                                    Defined
                                </td>

                                <td>
                                    Pending
                                </td>

                                <td>

                                    <span class="course-status">
                                        Pending Review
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



                            <!-- SAMPLE MODULE 4 -->

                            <tr>

                                <td>
                                    <strong>Module 4</strong>
                                </td>

                                <td>
                                    Available
                                </td>

                                <td>
                                    Defined
                                </td>

                                <td>
                                    Reviewed
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Standards Met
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
