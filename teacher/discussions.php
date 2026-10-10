<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Discussions';
$activeNav = 'discussions.php';
require '../includes/layout_top.php';
?>


                <section class="page-header">
                    <div>
                        <p class="card-label">Forum</p>
                        <h2>Respond to student questions and guide discussions.</h2>
                    </div>
                </section>

                <div class="panel-grid">

                    <!-- Open Threads -->
                    <article class="panel">

                        <div class="panel-header">
                            <p class="card-label">Questions</p>
                            <h3>Open threads</h3>
                        </div>

                        <div class="panel-list">

                            <div class="announcement-item">
                                <div>
                                    <h3>How do we normalize a many-to-many relationship?</h3>
                                    <p>Asked by Aisha Rahman • 14 min ago</p>
                                </div>
                            </div>

                            <div class="announcement-item">
                                <div>
                                    <h3>Can you clarify the difference between inner and outer joins?</h3>
                                    <p>Asked by David Kim • 1 hr ago</p>
                                </div>
                            </div>

                        </div>

                    </article>

                    <!-- Reply Panel -->
                    <article class="panel">

                        <div class="panel-header">
                            <p class="card-label">Reply</p>
                            <h3>Post an answer</h3>
                        </div>

                        <form class="form-grid">

                            <div class="form-field full-width">
                                <label>Topic</label>
                                <input type="text" value="Normalization guidance">
                            </div>

                            <div class="form-field full-width">
                                <label>Response</label>
                                <textarea rows="5">Introduce an associative table to break many-to-many relationships into two one-to-many relationships.</textarea>
                            </div>

                        </form>

                    </article>

                </div>
<?php require '../includes/layout_bottom.php'; ?>
