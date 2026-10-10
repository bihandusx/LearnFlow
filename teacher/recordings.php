<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Recordings';
$activeNav = 'recordings.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Lecture media</p>
                        <h2>Upload and review classroom recordings.</h2>
                    </div>
                    <div class="page-actions">
                        <button class="btn btn-primary" type="button">
                            <i class="fas fa-video"></i>
                            Upload Recording
                        </button>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <p class="card-label">New upload</p>
                        <h3>Video details</h3>
                    </div>
                    <form class="form-grid">
                        <div class="form-field">
                            <label>Video title</label>
                            <input type="text" value="Week 05 - Query Optimization">
                        </div>
                        <div class="form-field">
                            <label>Duration</label>
                            <input type="text" value="48 mins">
                        </div>
                        <div class="form-field full-width">
                            <label>Description</label>
                            <textarea rows="4">A walkthrough of query planning and indexing strategies for large datasets.</textarea>
                        </div>
                    </form>
                </section>
<?php require '../includes/layout_bottom.php'; ?>
