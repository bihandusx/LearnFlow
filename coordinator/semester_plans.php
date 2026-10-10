<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Semester Plans';
$activeNav = 'semester_plans.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Academic Planning
                    </p>

                    <h2>
                        Semester Plans
                    </h2>

                    <p>
                        Plan and organize academic semesters
                        for LearnFlow.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-calendar-week"></i>

                </div>


            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-calendar"></i>

                    </div>


                    <div>

                        <p>Total Semester Plans</p>

                        <h3>1</h3>

                    </div>


                </article>



                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-circle-check"></i>

                    </div>


                    <div>

                        <p>Active Semester</p>

                        <h3>1</h3>

                    </div>


                </article>


            </section>



            <!-- SEMESTER PLAN TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">


                    <div>

                        <h2>
                            Semester Plan Overview
                        </h2>

                        <p>
                            View and manage academic semester plans.
                        </p>

                    </div>
                  <br>

                    <button type="button"
                            class="btn-primary">

                        <i class="fas fa-plus"></i> 
                        Add Semester Plan

                    </button>


                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Plan ID</th>

                                <th>Semester</th>

                                <th>Academic Year</th>

                                <th>Start Date</th>

                                <th>End Date</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <tr>

                                <td>#001</td>


                                <td>

                                    <strong>
                                        Semester 1
                                    </strong>

                                </td>


                                <td>
                                    2026
                                </td>


                                <td>
                                    2026-01-05
                                </td>


                                <td>
                                    2026-05-30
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
                                        View

                                    </button>

                                </td>


                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
