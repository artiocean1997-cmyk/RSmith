<?php
/**
 * Shared Customers-style collapsible list filters (non-master modules).
 */

/**
 * Filter icon button for page toolbar.
 */
function crmListFilterToggleHtml($toggleId, $cardId, $title = 'Filters')
{
    $toggleId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $toggleId);
    $cardId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $cardId);
    return '<button type="button" class="crm-tool-btn" id="' . htmlspecialchars($toggleId) . '"'
        . ' data-crm-filter-toggle="' . htmlspecialchars($cardId) . '"'
        . ' title="' . htmlspecialchars($title) . '"'
        . ' aria-expanded="false" aria-controls="' . htmlspecialchars($cardId) . '">'
        . '<i class="fa-solid fa-filter"></i></button>';
}

/**
 * Basic filter card: Search + optional Status + Apply/Reset.
 *
 * @param array{
 *   card_id:string,
 *   form_id:string,
 *   reset_id?:string,
 *   search_placeholder?:string,
 *   show_status?:bool,
 *   extra_fields_html?:string,
 *   hidden?:bool
 * } $opts
 */
function crmListBasicFilterCardHtml(array $opts)
{
    $cardId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($opts['card_id'] ?? 'listFilterCard'));
    $formId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($opts['form_id'] ?? 'listFilterForm'));
    $resetId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($opts['reset_id'] ?? ($formId . 'Reset')));
    $placeholder = (string) ($opts['search_placeholder'] ?? 'Search...');
    $showStatus = !array_key_exists('show_status', $opts) || !empty($opts['show_status']);
    $extra = (string) ($opts['extra_fields_html'] ?? '');
    $hidden = !array_key_exists('hidden', $opts) || !empty($opts['hidden']);

    $html = '<div class="data-card data-card-pad crm-filter-card" id="' . htmlspecialchars($cardId) . '"'
        . ($hidden ? ' hidden' : '') . '>'
        . '<form id="' . htmlspecialchars($formId) . '" class="crm-filter-bar" autocomplete="off">'
        . '<div class="crm-row">'
        . '<div class="col-md-3"><div class="form-group crm-filter-item">'
        . '<label for="flt_q">Search</label>'
        . '<input type="text" id="flt_q" name="q" class="form-control" placeholder="' . htmlspecialchars($placeholder) . '">'
        . '</div></div>';

    if ($showStatus) {
        $html .= '<div class="col-md-3"><div class="form-group crm-filter-item">'
            . '<label for="flt_record_status">Status</label>'
            . '<select id="flt_record_status" name="record_status" class="form-control">'
            . '<option value="all">All</option>'
            . '<option value="active" selected>Active</option>'
            . '<option value="inactive">Inactive</option>'
            . '</select></div></div>';
    }

    $html .= $extra;
    $html .= '<div class="col-md-3 crm-filter-actions">'
        . '<button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>'
        . '<button type="button" class="btn-secondary" id="' . htmlspecialchars($resetId) . '">'
        . '<i class="fa-solid fa-rotate-left"></i> Reset</button>'
        . '</div></div></form></div>';

    return $html;
}

/**
 * Three-dot action menu (same pattern as Customers).
 * Pass pre-built .crm-action-item markup as $itemsHtml.
 */
function crmActionMenuHtml($itemsHtml)
{
    $itemsHtml = trim((string) $itemsHtml);
    if ($itemsHtml === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu" onclick="event.stopPropagation();">'
        . '<button type="button" class="crm-action-dots" title="Actions" aria-label="Actions" aria-expanded="false" aria-haspopup="true">'
        . '<i class="fa-solid fa-ellipsis-vertical"></i></button>'
        . '<div class="crm-action-dropdown" role="menu" hidden>' . $itemsHtml . '</div></div>';
}

/**
 * Single action menu item (link).
 */
function crmActionItemLink($url, $icon, $label, $extraClass = '', $extraAttrs = '')
{
    $cls = 'crm-action-item';
    $extraClass = trim((string) $extraClass);
    if ($extraClass !== '') {
        $cls .= ' ' . $extraClass;
    }
    $extraAttrs = trim((string) $extraAttrs);
    return '<a href="' . htmlspecialchars((string) $url) . '" class="' . htmlspecialchars($cls) . '" role="menuitem"'
        . ($extraAttrs !== '' ? ' ' . $extraAttrs : '') . '>'
        . '<i class="fa-solid ' . htmlspecialchars((string) $icon) . '"></i>'
        . '<span>' . htmlspecialchars((string) $label) . '</span></a>';
}
