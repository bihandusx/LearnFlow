<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Academic Schedules';
$activeNav = 'academic_schedules.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INFORMATION -->
            <section class="page-intro-card">

    <div>
        <p class="card-label">Academic Planning</p>

        <h2>Academic Schedules</h2>

        <p>
            Create and manage academic schedules for courses.
        </p>
    </div>

    <div class="page-intro-icon">
        <i class="fas fa-calendar-alt"></i>
    </div>

</section>


<section class="course-summary-grid">

    <article class="mini-stat-card">

        <div class="mini-stat-icon">
            <i class="fas fa-calendar"></i>
        </div>

        <div>
            <p>Total Schedules</p>
            <h3>0</h3>
        </div>

    </article>


    <article class="mini-stat-card">

        <div class="mini-stat-icon">
            <i class="fas fa-circle-check"></i>
        </div>

        <div>
            <p>Upcoming Classes</p>
            <h3>0</h3>
        </div>

    </article>

</section>


<section class="course-table-card">

    <div class="course-table-heading">

        <div>
            <h2>Academic Schedule Overview</h2>

            <p>
                Create and manage academic schedules for courses.
            </p>
        </div>
<br>
        <button class="btn-primary">
        <i class="fas fa-plus"></i>
        Add Schedule
    </button>

    </div>


    <div class="table-responsive">

        <table class="coordinator-table">

<thead>
    <tr>
        <th>Schedule ID</th>
        <th>Course</th>
        <th>Teacher</th>
        <th>Date</th>
        <th>Start Time</th>
        <th>End Time</th>
        <th>Location</th>
        <th>Status</th>
    </tr>
</thead>

            <tbody>

                <tbody>

    <tr>
        <td colspan="8" style="text-align:center;">
            No academic schedules available.
        </td>
    </tr>

</tbody>

            </tbody>

        </table>

    </div>

</section>
<?php require '../includes/layout_bottom.php'; ?>
