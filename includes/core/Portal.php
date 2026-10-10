<?php
/**
 * Builds the layout context for the current role: portal label/icon,
 * the grouped sidebar menu (filtered by admin level), the active menu item,
 * and the role's page stylesheet.
 *
 * Role bootstraps call:  extract(Portal::context('Teacher'));
 * which defines the variables used by includes/partials/layout_top.php.
 */
final class Portal
{
    private const PAGE_CSS = [
        'Admin'               => 'pages/admin.css',
        'Teacher'             => 'pages/teacher.css',
        'Student'             => 'pages/student.css',
        'Parent'              => 'pages/parent.css',
        'AcademicCoordinator' => 'pages/coordinator.css',
    ];

    public static function context(string $role): array
    {
        $nav = (require BASE_PATH . '/config/navigation.php')[$role];

        return [
            'portalRole'  => $role,
            'portalLabel' => $nav['label'],
            'portalIcon'  => $nav['icon'],
            'navGroups'   => self::visibleGroups($nav['groups']),
            'navItems'    => [],
            'userName'    => Auth::name(),
            'assetPath'   => url('assets') . '/',
            'extraCss'    => self::PAGE_CSS[$role] ?? null,
        ];
    }

    /** Removes items the current admin level may not see, then empty groups. */
    private static function visibleGroups(array $groups): array
    {
        $visible = [];
        foreach ($groups as $group) {
            $items = array_values(array_filter($group['items'], static function (array $item): bool {
                if (!array_key_exists('levels', $item)) {
                    return true;
                }
                return Auth::hasAdminLevel($item['levels']);
            }));
            if ($items) {
                $group['items'] = $items;
                $visible[] = $group;
            }
        }
        return $visible;
    }

    /** Project-relative path of the running script, e.g. "teacher/modules.php". */
    public static function currentPath(): string
    {
        $file = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
        $root = str_replace('\\', '/', BASE_PATH);
        return ltrim(strpos($file, $root) === 0 ? substr($file, strlen($root)) : basename($file), '/');
    }

    public static function isActive(array $item, ?string $activeNav = null): bool
    {
        $current = self::currentPath();
        if ($item['href'] === $current || in_array($current, $item['match'] ?? [], true)) {
            return true;
        }
        // Legacy pages set $activeNav = 'courses.php' (relative to their folder).
        return $activeNav !== null && $activeNav !== '' && basename($item['href']) === basename($activeNav)
            && dirname($item['href']) === dirname($current);
    }
}
