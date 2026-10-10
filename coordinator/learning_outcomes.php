<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Learning Outcomes';
$activeNav = 'learning_outcomes.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">

                <div>

                    <p class="card-label">
                        Academic Reporting
                    </p>

                    <h2>
                        Learning Outcomes
                    </h2>

                    <p>
                        Monitor student achievement against
                        the expected learning outcomes of
                        the course.
                    </p>

                </div>


                <div class="page-intro-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>

            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-list-check"></i>
                    </div>

                    <div>
                        <p>Total Learning Outcomes</p>
                        <h3>4</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-circle-check"></i>
                    </div>

                    <div>
                        <p>Outcomes Achieved</p>
                        <h3>2</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>

                    <div>
                        <p>Overall Achievement</p>
                        <h3>75%</h3>
                    </div>

                </article>


            </section>



            <!-- LEARNING OUTCOME TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">

                    <div>

                        <h2>
                            Learning Outcome Achievement
                        </h2>

                        <p>
                            Review student achievement for each
                            expected learning outcome.
                        </p>

                    </div>

                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Outcome ID</th>

                                <th>Learning Outcome</th>

                                <th>Related Module</th>

                                <th>Achievement Rate</th>

                                <th>Status</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE OUTCOME 1 -->

                            <tr>

                                <td>LO1</td>

                                <td>
                                    <strong>
                                        Understand fundamental concepts
                                    </strong>
                                </td>

                                <td>
                                    Module 1
                                </td>

                                <td>
                                    <strong>90%</strong>
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Achieved
                                    </span>

                                </td>

                            </tr>



                            <!-- SAMPLE OUTCOME 2 -->

                            <tr>

                                <td>LO2</td>

                                <td>
                                    <strong>
                                        Apply theoretical knowledge
                                    </strong>
                                </td>

                                <td>
                                    Module 2
                                </td>

                                <td>
                                    <strong>82%</strong>
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Achieved
                                    </span>

                                </td>

                            </tr>



                            <!-- SAMPLE OUTCOME 3 -->

                            <tr>

                                <td>LO3</td>

                                <td>
                                    <strong>
                                        Demonstrate practical skills
                                    </strong>
                                </td>

                                <td>
                                    Module 3
                                </td>

                                <td>
                                    <strong>68%</strong>
                                </td>

                                <td>

                                    <span class="course-status">
                                        In Progress
                                    </span>

                                </td>

                            </tr>



                            <!-- SAMPLE OUTCOME 4 -->

                            <tr>

                                <td>LO4</td>

                                <td>
                                    <strong>
                                        Complete practical activities
                                        independently
                                    </strong>
                                </td>

                                <td>
                                    Module 4
                                </td>

                                <td>
                                    <strong>60%</strong>
                                </td>

                                <td>

                                    <span class="course-status">
                                        In Progress
                                    </span>

                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
