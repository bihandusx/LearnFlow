<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Announcements';
$activeNav = 'announcements.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Communication</p>
                        <h2>Share updates and important notices with students.</h2>
                    </div>
                </section>

                <div class="panel-grid">
                    <article class="panel">
                        <div class="panel-header">
                            <p class="card-label">New announcement</p>
                            <h3>Create message</h3>
                        </div>
                        <form class="form-grid">
                            <div class="form-field full-width">
                                <label>Title</label>
                                <input type="text" value="Lab session moved to Room 204">
                            </div>
                            <div class="form-field full-width">
                                <label>Message</label>
                                <textarea rows="4">Please report to Room 204 for the lab session tomorrow. Bring your laptops and completed reading notes.</textarea>
                            </div>
                        </form>
                    </article>

                    <article class="panel">
                        <div class="panel-header">
                            <p class="card-label">Posted notices</p>
                            <h3>Recent announcements</h3>
                        </div>
                        <div class="panel-list">
                            <div class="announcement-item">
                                <div>
                                    <h3>Assignment deadline extended</h3>
                                    <p>Posted on 01 Aug 2026 • Dr. Amelia Chen</p>
                                </div>
                            </div>
                            <div class="announcement-item">
                                <div>
                                    <h3>Midterm review session</h3>
                                    <p>Posted on 29 Jul 2026 • Dr. Amelia Chen</p>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
<?php require '../includes/layout_bottom.php'; ?>
