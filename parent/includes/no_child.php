<?php
/**
 * Full "no child linked yet" page for parent pages that show child data.
 *
 * Include right after setting $pageTitle / $pageSubtitle:
 *   if (!$activeChildId) { require __DIR__ . '/includes/no_child.php'; }
 * It renders the layout with an empty state and stops the script, so the
 * page never queries data without a verified active child. A POST without a
 * linked child is sent to My Children instead of being processed.
 */
defined('BASE_PATH') || exit();

if (is_post()) {
    Flash::warning('Link your child to your account first.');
    redirect('parent/children.php');
}

require BASE_PATH . '/includes/partials/layout_top.php';
?>
<section class="card">
    <div class="empty-state">
        <i class="fa-solid fa-child-reaching"></i>
        <h3>No child linked yet</h3>
        <p>Once the institute office approves your link request, your child's courses, results, fees and more appear here.</p>
        <a href="<?= e(url('parent/children.php')) ?>" class="btn btn-primary"><i class="fa-solid fa-link"></i> Link your child</a>
    </div>
</section>
<?php
require BASE_PATH . '/includes/partials/layout_bottom.php';
exit();
