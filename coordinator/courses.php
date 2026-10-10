<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Courses';
$activeNav = 'courses.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INFORMATION -->

            <section class="page-intro-card">

                <div>

                    <p class="card-label">
                     Course Coordination 
                    </p>
                    <h2>Course Overview</h2>

                    <p>
                     View and monitor the academic course delivered through LearnFlow.
                    </p>

                </div>

                <div class="page-intro-icon">
                    <i class="fas fa-book-open"></i>
                </div>

            </section>



            <!-- COURSE SUMMARY -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-book"></i>
                    </div>

                    <div>
                        <p>Total Courses</p>
                        <h3>1</h3>
                    </div>

                </article>


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-circle-check"></i>
                    </div>

                    <div>
                        <p>Active Courses</p>
                        <h3>1</h3>
                    </div>

                </article>


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-users"></i>
                    </div>

                    <div>
                        <p>Current Batches</p>
                        <h3>1</h3>
                    </div>

                </article>


            </section>



            <!-- COURSE TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">

                    <div>

                        <h2>Course Overview</h2>

                        <p>
                            Academic courses currently available
                            in the system.
                        </p>

                    </div>

                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                        <tr>
                            <th>Course ID</th>
                            <th>Course Name</th>
                            <th>Description</th>
                            <th>Status</th>
                        </tr>

                        </thead>


                        <tbody>


                        <!-- UI sample data -->

                        <tr>

                            <td>#001</td>

                            <td>
                                <strong>
                                    Web Development
                                </strong>
                            </td>

                            <td>
                                Web development course
                            </td>

                            <td>

                                <span class="course-status active-status">
                                    Active
                                </span>

                            </td>

                        </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
