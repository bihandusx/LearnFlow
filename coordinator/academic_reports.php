<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Academic Reports';
$activeNav = 'academic_reports.php';
require '../includes/layout_top.php';
?>



            <!-- ======================================
                 PAGE INTRODUCTION
                 ====================================== -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Academic Reporting
                    </p>

                    <h2>
                        Academic Reports
                    </h2>

                    <p>
                        Generate and view academic reports for LearnFlow.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-chart-line"></i>

                </div>


            </section>



            <!-- ======================================
                 REPORT SUMMARY
                 ====================================== -->

            <section class="course-summary-grid">


                <!-- TOTAL REPORTS -->

                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-file-lines"></i>

                    </div>


                    <div>

                        <p>
                            Total Reports
                        </p>

                        <h3>
                            0
                        </h3>

                    </div>


                </article>



                <!-- RECENT REPORTS -->

                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-calendar"></i>

                    </div>


                    <div>

                        <p>
                            Recent Reports
                        </p>

                        <h3>
                            0
                        </h3>

                    </div>


                </article>


            </section>



            <!-- ======================================
                 REPORT TABLE
                 ====================================== -->

            <section class="course-table-card">


                <div class="course-table-heading">


                    <div>

                        <h2>
                            Report Overview
                        </h2>

                        <p>
                            Generated academic reports will appear here.
                        </p>

                    </div>


                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Report ID</th>

                                <th>Report Name</th>

                                <th>Report Type</th>

                                <th>Generated Date</th>

                                <th>Status</th>

                            </tr>

                        </thead>


                        <tbody>


                            <tr>

                                <td colspan="5"
                                    class="empty-state">

                                    <i class="fas fa-chart-bar"></i>

                                    <p>
                                        No academic reports generated yet.
                                    </p>

                                </td>

                            </tr>


                        </tbody>


                    </table>


                </div>


            </section>
<?php require '../includes/layout_bottom.php'; ?>
