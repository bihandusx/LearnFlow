<?php
require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Resources';
$activeNav = 'resources.php';
require '../includes/layout_top.php';
?>

                <section class="page-header">
                    <div>
                        <p class="card-label">Course materials</p>
                        <h2>Upload and organize learning resources for your students.</h2>
                    </div>
                    <div class="page-actions">
                        <button class="btn btn-primary" type="button">
                            <i class="fas fa-upload"></i>
                            Upload Resource
                        </button>
                    </div>
                </section>

                <section class="panel upload-panel">
                    <div class="upload-box">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <h3>Drop files here or browse</h3>
                        <p>PDFs, slides, and handouts are supported.</p>
                        <button class="btn btn-primary" type="button">Choose Files</button>
                    </div>
                </section>

                <section class="panel-list">
                    <article class="resource-item">
                        <div>
                            <h3>Lecture Notes - Week 03.pdf</h3>
                            <p>Uploaded on 22 Jul 2026 • 2.4 MB</p>
                        </div>
                        <div class="action-group">
                            <button class="btn btn-ghost" type="button">Download</button>
                            <button class="btn btn-secondary" type="button">Delete</button>
                        </div>
                    </article>
                </section>
<?php require '../includes/layout_bottom.php'; ?>
