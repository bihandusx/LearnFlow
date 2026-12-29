<?php
/**
 * Pager for admin list pages.
 *   $pager = AdminRepository::paginate($total, input_int('page', 1), 25);
 *   require __DIR__ . '/includes/pagination.php';
 * Keeps the current GET filters in every page link.
 */
if (($pager['pages'] ?? 1) <= 1) {
    return;
}

$query = array_filter($_GET, static fn ($v, $k) => is_string($v) && $k !== 'page', ARRAY_FILTER_USE_BOTH);
$pageLink = static fn (int $n): string => url(Portal::currentPath(), $query + ['page' => $n]);
$from = max(1, $pager['page'] - 2);
$to = min($pager['pages'], $pager['page'] + 2);
?>
<nav class="pager" aria-label="Pagination">
    <span class="pager-info">Page <?= (int) $pager['page'] ?> of <?= (int) $pager['pages'] ?> · <?= (int) $pager['total'] ?> records</span>
    <div class="pager-links">
        <?php if ($pager['page'] > 1): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($pageLink($pager['page'] - 1)) ?>" aria-label="Previous page"><i class="fa-solid fa-chevron-left"></i></a>
        <?php endif; ?>
        <?php for ($n = $from; $n <= $to; $n++): ?>
            <a class="btn btn-sm <?= $n === $pager['page'] ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e($pageLink($n)) ?>"><?= $n ?></a>
        <?php endfor; ?>
        <?php if ($pager['page'] < $pager['pages']): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($pageLink($pager['page'] + 1)) ?>" aria-label="Next page"><i class="fa-solid fa-chevron-right"></i></a>
        <?php endif; ?>
    </div>
</nav>
