<?php
/**
 * Shared Active / Inactive status cell for list grids.
 *
 * Usage:
 *   crmRecordStatusToggleHtml($id, $isActive, [
 *     'can_toggle' => true,
 *     'status_url' => app_url('module/ajax_status.php'), // POST id + status
 *     // OR use GET soft-delete endpoints:
 *     'activate_url' => app_url('module/restore.php?id='.$id),
 *     'deactivate_url' => app_url('module/delete.php?id='.$id),
 *   ]);
 */

/**
 * @param int $id
 * @param bool $isActive
 * @param array{
 *   can_toggle?:bool,
 *   status_url?:string,
 *   activate_url?:string,
 *   deactivate_url?:string,
 *   active_label?:string,
 *   inactive_label?:string
 * } $opts
 */
function crmRecordStatusToggleHtml($id, $isActive, array $opts = [])
{
    $id = (int) $id;
    $isActive = (bool) $isActive;
    $canToggle = !empty($opts['can_toggle']);
    $activeLabel = (string) ($opts['active_label'] ?? 'Active');
    $inactiveLabel = (string) ($opts['inactive_label'] ?? 'Inactive');
    $cur = $isActive ? 'active' : 'inactive';
    $curLabel = $isActive ? $activeLabel : $inactiveLabel;

    if (!$canToggle || $id <= 0) {
        $cls = $isActive ? 'is-active' : 'is-inactive';
        return '<span class="crm-status-pill is-static ' . $cls . '">'
            . htmlspecialchars($curLabel)
            . '</span>';
    }

    $statusUrl = trim((string) ($opts['status_url'] ?? ''));
    $activateUrl = trim((string) ($opts['activate_url'] ?? ''));
    $deactivateUrl = trim((string) ($opts['deactivate_url'] ?? ''));

    $attrs = ' data-id="' . $id . '" data-status="' . $cur . '"';
    if ($statusUrl !== '') {
        $attrs .= ' data-status-url="' . htmlspecialchars($statusUrl) . '"';
    }
    if ($activateUrl !== '') {
        $attrs .= ' data-activate-url="' . htmlspecialchars($activateUrl) . '"';
    }
    if ($deactivateUrl !== '') {
        $attrs .= ' data-deactivate-url="' . htmlspecialchars($deactivateUrl) . '"';
    }

    $pillCls = $isActive ? 'is-user-active' : 'is-user-inactive';

    return '<div class="crm-action-menu crm-status-menu js-crm-status-menu"' . $attrs . '>'
        . '<button type="button" class="crm-status-pill js-crm-status-trigger ' . $pillCls . '"'
        . ' aria-haspopup="true" aria-expanded="false">'
        . '<span class="js-crm-status-label">' . htmlspecialchars($curLabel) . '</span>'
        . '<i class="fa-solid fa-chevron-down" aria-hidden="true"></i>'
        . '</button>'
        . '<ul class="crm-action-dropdown crm-status-dropdown" role="menu" hidden>'
        . '<li><button type="button" class="crm-action-item is-success js-crm-status-opt'
        . ($isActive ? ' is-current' : '') . '" data-status="active" role="menuitem">'
        . '<i class="fa-solid fa-circle-check"></i><span>' . htmlspecialchars($activeLabel) . '</span></button></li>'
        . '<li><button type="button" class="crm-action-item is-danger js-crm-status-opt'
        . (!$isActive ? ' is-current' : '') . '" data-status="inactive" role="menuitem">'
        . '<i class="fa-solid fa-circle-xmark"></i><span>' . htmlspecialchars($inactiveLabel) . '</span></button></li>'
        . '</ul></div>';
}
