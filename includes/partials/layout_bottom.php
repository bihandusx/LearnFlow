<?php
/**
 * Shared bottom half of every portal page. Loads assets/js/app.js which
 * powers the sidebar drawer, collapsible groups, theme toggle, dropdowns,
 * confirm dialogs and automatic CSRF tokens on POST forms.
 */
?>
        </div>
        <footer class="app-footer">
            <span>&copy; <?php echo date('Y'); ?> LearnFlow Institute Management System</span>
            <span>Signed in as <?php echo e(role_label($portalRole ?? Auth::role())); ?></span>
        </footer>
    </main>
</div>

<div class="modal" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="confirmTitle" hidden>
    <div class="modal-dialog">
        <div class="modal-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <h2 id="confirmTitle">Are you sure?</h2>
        <p id="confirmMessage">This action cannot be undone.</p>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-confirm-cancel>Cancel</button>
            <button type="button" class="btn btn-danger" data-confirm-ok>Yes, continue</button>
        </div>
    </div>
</div>

<script src="<?php echo e(asset('js/app.js')); ?>"></script>
<?php foreach ((array) ($extraJs ?? []) as $script): ?>
<script src="<?php echo e(asset('js/' . $script)); ?>"></script>
<?php endforeach; ?>
</body>
</html>
