<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Reveiw Assignments';
$activeNav = 'Review_assignments.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INFORMATION -->
        <section class="page-intro-card">
                
             <div>
                <p class="card-label">Teacher Course Assignment</p>
                <h2>Teacher Assignments</h2>
                <p>
                     View and manage teacher assignments for academic courses.
                </p>
            </div>
            
            <div class="page-intro-icon">
                <i class="fas fa-chalkboard-teacher"></i>
            </div>
        </section>
        
        <section class="course-summary-grid">
            <article class="mini-stat-card">
                <div class="mini-stat-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
                
                <div>
                    <p>Total Teachers</p>
                    <h3>1</h3>
                </div>
            </article>
            
            <article class="mini-stat-card">
                <div class="mini-stat-icon">
                    <i class="fas fa-book-open"></i>
                </div>
                
                <div>
                    <p>Assigned Courses</p>
                    <h3>1</h3>
                </div>
            </article>
            
            <article class="mini-stat-card">
                <div class="mini-stat-icon">
                    <i class="fas fa-link"></i>
                </div>
                
                <div>
                    <p>Assignments</p>
                    <h3>1</h3>
                </div>
            </article>
        </section>
        
        <section class="course-table-card">

            <div class="course-table-heading">
                <div>
                    <h2>Teacher Course Overview</h2>
                    <p>
                        View teachers currently assigned to academic courses.
                    </p>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="coordinator-table">
                    <thead>
                        <tr>
                            <th>Assignment ID</th>
                            <th>Teacher</th>
                            <th>Course</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    
                    <tbody>

                     <!-- UI sample data -->

                        <tr>
                            <td>#001</td>
                            <td>
                                <strong>Teacher Himaa</strong>
                            </td>
                            <td>Web Development</td>
                            <td>
                                <span class="course-status active-status">
                                    Assigned
                                </span>
                            </td>
                        </tr>

                    </tbody>

                </table>
            </div>
        </section>
<?php require '../includes/layout_bottom.php'; ?>
