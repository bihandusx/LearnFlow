<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Quizzes';
$activeNav = 'quizzes.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Examination tools</p>
                        <h2>Create quizzes and exams with structured questions.</h2>
                    </div>
                </section>

                <div class="panel-grid">
                    <article class="panel">
                        <div class="panel-header">
                            <p class="card-label">New quiz</p>
                            <h3>Quiz details</h3>
                        </div>
                        <form class="form-grid">
                            <div class="form-field">
                                <label>Quiz title</label>
                                <input type="text" value="Midterm Review Quiz">
                            </div>
                            <div class="form-field">
                                <label>Course</label>
                                <input type="text" value="Database Systems">
                            </div>
                            <div class="form-field full-width">
                                <label>Instructions</label>
                                <textarea rows="4">Select the best answer for each statement. You have 30 minutes to complete.</textarea>
                            </div>
                        </form>
                    </article>

                    <article class="panel">
                        <div class="panel-header">
                            <p class="card-label">Question bank</p>
                            <h3>Sample questions</h3>
                        </div>
                        <div class="panel-list">
                            <div class="resource-item">
                                <div>
                                    <h3>Question 1 • SQL Joins</h3>
                                    <p>Which JOIN returns only matching rows?</p>
                                </div>
                                <button class="btn btn-ghost" type="button">Edit</button>
                            </div>
                            <div class="resource-item">
                                <div>
                                    <h3>Question 2 • Normalization</h3>
                                    <p>What is the goal of 3NF?</p>
                                </div>
                                <button class="btn btn-ghost" type="button">Edit</button>
                            </div>
                        </div>
                    </article>
                </div>
<?php require '../includes/layout_bottom.php'; ?>
