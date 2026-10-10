<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Academic Terms';
$activeNav = 'academic_terms.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INFORMATION -->
              <section class="page-intro-card">

    <div>
        <p class="card-label">Academic Planning</p>

        <h2>Academic Terms</h2>

        <p>
            Plan and manage academic periods in LearnFlow.
        </p>
    </div>

    <div class="page-intro-icon">
        <i class="fas fa-calendar-week"></i>
    </div>

</section>


<section class="course-summary-grid">

    <article class="mini-stat-card">

        <div class="mini-stat-icon">
            <i class="fas fa-calendar"></i>
        </div>

        <div>
            <p>Total Terms</p>
            <h3>1</h3>
        </div>

    </article>


    <article class="mini-stat-card">

        <div class="mini-stat-icon">
            <i class="fas fa-circle-check"></i>
        </div>

        <div>
            <p>Active Terms</p>
            <h3>1</h3>
        </div>

    </article>

</section>


<section class="course-table-card">

    <div class="course-table-heading">

        <div>
            <h2>Academic Term Overview</h2>

            <p>
                View the academic terms currently available
                in the system.
            </p>
        </div>

    </div>


    <div class="table-responsive">

        <table class="coordinator-table">

            <thead>

                <tr>
                    <th>Term ID</th>
                    <th>Term Name</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Status</th>
                </tr>

            </thead>

            <tbody>

                <tr>

                    <td>#001</td>

                    <td>
                        <strong>2026 Semester 1</strong>
                    </td>

                    <td>2026-01-05</td>

                    <td>2026-05-30</td>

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
