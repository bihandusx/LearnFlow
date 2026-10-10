<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Course Completion';
$activeNav = 'course_progress.php';
require '../includes/layout_top.php';
?>


    <!-- PAGE INTRO -->
    <section class="page-intro-card">

        <div>
            <p class="card-label">Academic Monitoring</p>

            <h2>Course Completion</h2>

            <p>
                Monitor the overall completion progress of the
                LearnFlow course and its modules.
            </p>
        </div>

        <div class="page-intro-icon">
            <i class="fas fa-chart-line"></i>
        </div>

    </section>


    <!-- SUMMARY CARDS -->
    <section class="course-summary-grid">

        <article class="mini-stat-card">

            <div class="mini-stat-icon">
                <i class="fas fa-book-open"></i>
            </div>

            <div>
                <p>Total Courses</p>
                <h3>1</h3>
            </div>

        </article>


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
                <p>Completed Modules</p>
                <h3>2</h3>
            </div>

        </article>


        <article class="mini-stat-card">

            <div class="mini-stat-icon">
                <i class="fas fa-percent"></i>
            </div>

            <div>
                <p>Overall Completion</p>
                <h3>50%</h3>
            </div>

        </article>

    </section>


    <!-- COURSE OVERVIEW -->
    <section class="course-table-card">

        <div class="course-table-heading">

            <div>
                <h2>Course Progress Overview</h2>

                <p>
                    Track module completion within the course.
                </p>
            </div>

        </div>


        <div class="table-responsive">

            <table class="coordinator-table">

                <thead>

                    <tr>
                        <th>Module ID</th>
                        <th>Module Name</th>
                        <th>Progress</th>
                        <th>Status</th>
                    </tr>

                </thead>


                <tbody>

                    <tr>

                        <td>#M001</td>

                        <td>
                            <strong>Module 1</strong>
                        </td>

                        <td>
                            <strong>100%</strong>
                        </td>

                        <td>
                            <span class="course-status active-status">
                                Completed
                            </span>
                        </td>

                    </tr>


                    <tr>

                        <td>#M002</td>

                        <td>
                            <strong>Module 2</strong>
                        </td>

                        <td>
                            <strong>100%</strong>
                        </td>

                        <td>
                            <span class="course-status active-status">
                                Completed
                            </span>
                        </td>

                    </tr>


                    <tr>

                        <td>#M003</td>

                        <td>
                            <strong>Module 3</strong>
                        </td>

                        <td>
                            <strong>0%</strong>
                        </td>

                        <td>
                            <span class="course-status">
                                Not Started
                            </span>
                        </td>

                    </tr>


                    <tr>

                        <td>#M004</td>

                        <td>
                            <strong>Module 4</strong>
                        </td>

                        <td>
                            <strong>0%</strong>
                        </td>

                        <td>
                            <span class="course-status">
                                Not Started
                            </span>
                        </td>

                    </tr>

                </tbody>

            </table>

        </div>

    </section>
<?php require '../includes/layout_bottom.php'; ?>
