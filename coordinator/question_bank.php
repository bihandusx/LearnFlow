<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Question Bank';
$activeNav = 'question_bank.php';
require '../includes/layout_top.php';
?>



            <!-- PAGE INTRO -->

            <section class="page-intro-card">


                <div>

                    <p class="card-label">
                        Content Quality Management
                    </p>

                    <h2>
                        Question Bank
                    </h2>

                    <p>
                        Maintain and organize academic questions
                        for assessments within the course.
                    </p>

                </div>


                <div class="page-intro-icon">

                    <i class="fas fa-question-circle"></i>

                </div>


            </section>



            <!-- SUMMARY CARDS -->

            <section class="course-summary-grid">


                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-list"></i>

                    </div>


                    <div>

                        <p>Total Questions</p>

                        <h3>3</h3>

                    </div>


                </article>



                <article class="mini-stat-card">


                    <div class="mini-stat-icon">

                        <i class="fas fa-layer-group"></i>

                    </div>


                    <div>

                        <p>Modules Covered</p>

                        <h3>2</h3>

                    </div>


                </article>


            </section>



            <!-- QUESTION TABLE -->

            <section class="course-table-card">


                <div class="course-table-heading">


                    <div>

                        <h2>
                            Question Overview
                        </h2>

                        <p>
                            Review questions maintained for
                            course assessments.
                        </p>

                    </div>


                    <button type="button"
                            class="btn-primary">

                        <i class="fas fa-plus"></i>
                        Add Question

                    </button>


                </div>



                <div class="table-responsive">


                    <table class="coordinator-table">


                        <thead>

                            <tr>

                                <th>Question ID</th>

                                <th>Question</th>

                                <th>Module</th>

                                <th>Type</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>


                        <tbody>


                            <!-- SAMPLE QUESTION 1 -->

                            <tr>

                                <td>#Q001</td>

                                <td>
                                    <strong>
                                        What is the purpose of this concept?
                                    </strong>
                                </td>

                                <td>
                                    Module 1
                                </td>

                                <td>
                                    MCQ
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



                            <!-- SAMPLE QUESTION 2 -->

                            <tr>

                                <td>#Q002</td>

                                <td>
                                    <strong>
                                        Explain the main concept.
                                    </strong>
                                </td>

                                <td>
                                    Module 1
                                </td>

                                <td>
                                    Short Answer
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



                            <!-- SAMPLE QUESTION 3 -->

                            <tr>

                                <td>#Q003</td>

                                <td>
                                    <strong>
                                        Describe the practical application.
                                    </strong>
                                </td>

                                <td>
                                    Module 2
                                </td>

                                <td>
                                    Essay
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
