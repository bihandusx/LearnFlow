<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Attendance Statistics';
$activeNav = 'attendance_statistics.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Academic Monitoring
                    </p>

                    <h2>
                        Attendance Statistics
                    </h2>

                    <p>
                        Monitor student attendance and identify
                        attendance patterns within the course.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-clipboard-check"></i>

                </div>


            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-user-graduate"></i>
                    </div>

                    <div>
                        <p>Total Students</p>
                        <h3>30</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>

                    <div>
                        <p>Average Attendance</p>
                        <h3>88%</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>

                    <div>
                        <p>Classes Conducted</p>
                        <h3>20</h3>
                    </div>

                </article>



                <article class="mini-stat-card">

                    <div class="mini-stat-icon">
                        <i class="fas fa-user-check"></i>
                    </div>

                    <div>
                        <p>Students Above 80%</p>
                        <h3>24</h3>
                    </div>

                </article>


            </section>



            <!-- ATTENDANCE TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">

                    <div>

                        <h2>
                            Student Attendance Overview
                        </h2>

                        <p>
                            Review attendance percentages of
                            students enrolled in the course.
                        </p>

                    </div>

                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Student ID</th>

                                <th>Student Name</th>

                                <th>Classes Conducted</th>

                                <th>Present</th>

                                <th>Absent</th>

                                <th>Attendance Rate</th>

                                <th>Status</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE STUDENT 1 -->

                            <tr>

                                <td>#S001</td>

                                <td>
                                    <strong>Student 1</strong>
                                </td>

                                <td>20</td>

                                <td>19</td>

                                <td>1</td>

                                <td>
                                    <strong>95%</strong>
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Good
                                    </span>

                                </td>

                            </tr>



                            <!-- SAMPLE STUDENT 2 -->

                            <tr>

                                <td>#S002</td>

                                <td>
                                    <strong>Student 2</strong>
                                </td>

                                <td>20</td>

                                <td>17</td>

                                <td>3</td>

                                <td>
                                    <strong>85%</strong>
                                </td>

                                <td>

                                    <span class="course-status active-status">
                                        Good
                                    </span>

                                </td>

                            </tr>



                            <!-- SAMPLE STUDENT 3 -->

                            <tr>

                                <td>#S003</td>

                                <td>
                                    <strong>Student 3</strong>
                                </td>

                                <td>20</td>

                                <td>14</td>

                                <td>6</td>

                                <td>
                                    <strong>70%</strong>
                                </td>

                                <td>

                                    <span class="course-status">
                                        Needs Attention
                                    </span>

                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
