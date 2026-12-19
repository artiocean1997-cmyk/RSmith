<?php
/**
 * Quotation helper — CRUD + items + list AJAX
 */

/**
 * Soft-sanitize HTML from CKEditor (remarks / terms).
 */
function sanitizeQuotationHtml($html)
{
    $html = trim((string) $html);
    if ($html === '') {
        return '';
    }
    // Empty CKEditor body
    if (preg_match('/^<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>$/i', $html)) {
        return '';
    }
    $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
    $html = preg_replace('#<iframe\b[^>]*>.*?</iframe>#is', '', $html);
    $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
    $html = preg_replace('#javascript\s*:#i', '', $html);
    return trim((string) $html);
}

function ensureQuotationTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!function_exists('syncDatabase')) {
        require_once __DIR__ . '/dbsync.php';
    }
    syncDatabase($conn, false);
}

function generateQuotationNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureQuotationTables($conn);
    if (!function_exists('getQuotationNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getQuotationNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT quotation_no FROM quotation WHERE quotation_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['quotation_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/**
 * Active customers for quotation dropdown.
 * @return array<int, array{label:string,name:string,company:string,phone:string,code:string}>
 */
function getQuotationCustomerOptions()
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    if (!function_exists('ensureCustomerTables')) {
        require_once __DIR__ . '/customer_helper.php';
    }
    ensureCustomerTables($conn);

    $out = [];
    $hasCurrency = dbTableExists($conn, 'master_countries')
        && in_array('currency_symbol', dbTableColumns($conn, 'master_countries'), true);
    $currencySelect = $hasCurrency ? 'co.currency_symbol' : "'' AS currency_symbol";
    $currencyJoin = $hasCurrency ? 'LEFT JOIN master_countries co ON co.id = c.country_id' : '';
    $res = $conn->query(
        "SELECT c.id, c.customer_code, c.customer_name, c.contact_person, c.gstin,
                c.phone, c.whatsapp, c.email, c.address, c.billing_address, c.shipping_address,
                c.country_id, c.state_id, ci.name AS city_name, st.name AS state_name,
                {$currencySelect}
         FROM customers c
         LEFT JOIN master_cities ci ON ci.id = c.city_id
         LEFT JOIN master_states st ON st.id = c.state_id
         {$currencyJoin}
         WHERE c.status = 'active'
         ORDER BY c.customer_name ASC, c.id DESC
         LIMIT 5000"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $name = trim((string) ($row['customer_name'] ?? ''));
            $code = trim((string) ($row['customer_code'] ?? ''));
            $company = '';
            $contact = trim((string) ($row['contact_person'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $whatsapp = trim((string) ($row['whatsapp'] ?? ''));
            if ($phone === '') {
                $phone = $whatsapp;
            }
            $locParts = array_filter([
                trim((string) ($row['city_name'] ?? '')),
                trim((string) ($row['state_name'] ?? '')),
            ]);
            $location = implode(', ', $locParts);
            $label = $name !== '' ? $name : ('#' . $id);
            if ($code !== '') {
                $label .= ' (' . $code . ')';
            }
            $out[$id] = [
                'label'            => $label,
                'name'             => $name,
                'company'          => $company,
                'contact'          => $contact,
                'gstin'            => trim((string) ($row['gstin'] ?? '')),
                'phone'            => $phone,
                'whatsapp'         => $whatsapp,
                'email'            => trim((string) ($row['email'] ?? '')),
                'address'          => trim((string) ($row['address'] ?? '')),
                'billing_address'  => trim((string) ($row['billing_address'] ?? '')),
                'shipping_address' => trim((string) ($row['shipping_address'] ?? '')),
                'location'         => $location,
                'code'             => $code,
                'country_id'       => (int) ($row['country_id'] ?? 0),
                'state_id'         => (int) ($row['state_id'] ?? 0),
                'currency_symbol'  => trim((string) ($row['currency_symbol'] ?? '')) !== ''
                    ? trim((string) $row['currency_symbol'])
                    : (function_exists('getCountryCurrencySymbol')
                        ? getCountryCurrencySymbol((int) ($row['country_id'] ?? 0), $conn)
                        : '₹'),
            ];
        }
    }
    return $out;
}

/**
 * Global product display name: "Name - Variant (CODE)" / "Name (CODE)".
 */
function formatCrmProductLabel($productName, $variantName = '', $code = '')
{
    $name = trim((string) $productName);
    $variant = trim((string) $variantName);
    $code = trim((string) $code);
    $label = $name;
    if ($variant !== '') {
        $label = $label !== '' ? ($label . ' - ' . $variant) : $variant;
    }
    if ($code !== '') {
        $label = $label !== '' ? ($label . ' (' . $code . ')') : $code;
    }
    return $label !== '' ? $label : '—';
}

/**
 * Build display label from product option row (+ optional variant row).
 *
 * @param array $product
 * @param array|null $variant
 */
function crmProductOptionLabel(array $product, $variant = null)
{
    $name = (string) ($product['name'] ?? '');
    if (is_array($variant) && $variant !== []) {
        $vName = (string) ($variant['name'] ?? '');
        $code = trim((string) ($variant['code'] ?? ''));
        if ($code === '') {
            $code = trim((string) ($product['code'] ?? ''));
        }
        return formatCrmProductLabel($name, $vName, $code);
    }
    return formatCrmProductLabel($name, '', (string) ($product['code'] ?? ''));
}

/**
 * Resolve label for an existing line (prefers stored name, else options map).
 *
 * @param array<int, array> $productOptions
 */
function crmProductLineLabel($productId, $variantId, array $productOptions, $storedName = '')
{
    $storedName = trim((string) $storedName);
    if ($storedName !== '') {
        return $storedName;
    }
    $productId = (int) $productId;
    $variantId = (int) $variantId;
    $product = $productOptions[$productId] ?? null;
    if (!is_array($product)) {
        return $productId > 0 ? ('#' . $productId) : '—';
    }
    if ($variantId > 0) {
        foreach ((array) ($product['variants'] ?? []) as $vr) {
            if ((int) ($vr['id'] ?? 0) === $variantId) {
                return (string) ($vr['label'] ?? crmProductOptionLabel($product, $vr));
            }
        }
    }
    return (string) ($product['label'] ?? crmProductOptionLabel($product));
}

function getQuotationProductOptions()
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    $out = [];

    // Build SELECT only from columns that exist (older DBs may miss hsn/gst/description)
    $cols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'master_products') : [];
    if ($cols === []) {
        $cols = ['id', 'name', 'code', 'hsn', 'unit', 'price', 'gst_rate', 'description'];
    }
    $want = ['id', 'name', 'code', 'hsn', 'unit', 'price', 'gst_rate', 'description'];
    $select = [];
    foreach ($want as $c) {
        if (in_array($c, $cols, true)) {
            $select[] = '`' . $c . '`';
        }
    }
    if (!in_array('id', $cols, true) || !in_array('name', $cols, true)) {
        return $out;
    }

    $sql = 'SELECT ' . implode(', ', $select)
        . " FROM master_products WHERE status = 'active' ORDER BY name ASC";
    $res = $conn->query($sql);
    if (!$res) {
        // Fallback: minimal columns
        $res = $conn->query(
            "SELECT id, name, code FROM master_products WHERE status = 'active' ORDER BY name ASC"
        );
    }
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $name = (string) $row['name'];
            $code = trim((string) ($row['code'] ?? ''));
            $out[(int) $row['id']] = [
                'label'       => formatCrmProductLabel($name, '', $code),
                'name'        => $name,
                'code'        => $code,
                'hsn'         => trim((string) ($row['hsn'] ?? '')),
                'unit'        => trim((string) ($row['unit'] ?? '')),
                'price'       => (float) ($row['price'] ?? 0),
                'gst_rate'    => (float) ($row['gst_rate'] ?? 0),
                'description' => trim((string) ($row['description'] ?? '')),
                'variants'    => [],
            ];
        }
    }
    if ($out !== [] && function_exists('dbTableExists') && dbTableExists($conn, 'master_product_variants')) {
        $vRes = $conn->query(
            "SELECT id, product_id, name, code, price
             FROM master_product_variants
             WHERE status = 'active'
             ORDER BY sort_order ASC, id ASC"
        );
        if ($vRes) {
            while ($vr = $vRes->fetch_assoc()) {
                $pid = (int) ($vr['product_id'] ?? 0);
                if (!isset($out[$pid])) {
                    continue;
                }
                $variant = [
                    'id'    => (int) $vr['id'],
                    'name'  => trim((string) ($vr['name'] ?? '')),
                    'code'  => trim((string) ($vr['code'] ?? '')),
                    'price' => (float) ($vr['price'] ?? 0),
                ];
                $variant['label'] = crmProductOptionLabel($out[$pid], $variant);
                $out[$pid]['variants'][] = $variant;
            }
        }
    }
    return $out;
}

function getQuotationRow($id)
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM quotation WHERE id = ' . $id . ' LIMIT 1');
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    if ($row !== null) {
        $tcId = (int) ($row['terms_condition_id'] ?? 0);
        if ($tcId > 0 && trim((string) ($row['terms_conditions'] ?? '')) === '') {
            $row['terms_conditions'] = getQuotationTermsContent($tcId, $conn);
        }
        $tbId = (int) ($row['transport_by_id'] ?? 0);
        if ($tbId > 0) {
            $row['transport_by'] = getQuotationMasterName('master_transport_by', $tbId, $conn);
        }
        $tdId = (int) ($row['transport_details_id'] ?? 0);
        if ($tdId > 0) {
            $row['transporter_detail'] = getQuotationMasterName('master_transporter_details', $tdId, $conn);
        }
        $row['transport_by_name'] = (string) ($row['transport_by'] ?? '');
        $row['transport_details_name'] = (string) ($row['transporter_detail'] ?? '');
    }
    return $row;
}

/**
 * Master row name by id (transport_by / transporter_details).
 */
function getQuotationMasterName($table, $id, $conn = null)
{
    $id = (int) $id;
    if ($id <= 0) {
        return '';
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $res = $conn->query('SELECT name FROM `' . $table . '` WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($r = $res->fetch_assoc())) ? (string) ($r['name'] ?? '') : '';
}

/**
 * Full public URL for the stored quotation PDF (quotation.pdf_url holds the project-relative path).
 */
function getQuotationPdfUrl($pdfRelPath)
{
    $rel = ltrim(str_replace('\\', '/', trim((string) $pdfRelPath)), '/');
    if ($rel === '') {
        return '';
    }
    $abs = dirname(__DIR__) . '/' . $rel;
    if (!is_file($abs)) {
        return '';
    }
    return app_full_url($rel) . '?v=' . (string) (@filemtime($abs) ?: time());
}

/**
 * Terms & Conditions master content by id.
 */
function getQuotationTermsContent($termsId, $conn = null)
{
    $termsId = (int) $termsId;
    if ($termsId <= 0) {
        return '';
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $res = $conn->query('SELECT content FROM master_terms_conditions WHERE id = ' . $termsId . ' LIMIT 1');
    return ($res && ($r = $res->fetch_assoc())) ? (string) ($r['content'] ?? '') : '';
}

function quotationRoundMoney($n)
{
    return round((float) $n, 2);
}

function quotationDiscountPart($base, $pct, $amount)
{
    $base = max(0, (float) $base);
    $pct = max(0, min(100, (float) $pct));
    if ($pct > 0) {
        return quotationRoundMoney($base * $pct / 100);
    }
    $amount = max(0, (float) $amount);
    if ($amount > $base) {
        $amount = $base;
    }
    return quotationRoundMoney($amount);
}

/**
 * Line price → discount → rate → nearest-rupee amount.
 * Cash + additional discount reduce taxable in proportion to line amount.
 * GST is on taxable. Grand total is the nearest rupee.
 *
 * @param array<int, array<string, mixed>> $lines
 * @param array<string, mixed> $header
 * @return array<string, mixed>
 */
function quotationCalcDocument(array $lines, array $header)
{
    $applyGst = !empty($header['apply_gst']);
    $outLines = [];
    $amounts = [];
    foreach ($lines as $line) {
        $qty = (float) ($line['qty'] ?? 0);
        if ($qty <= 0) {
            $qty = 1;
        }
        $price = max(0, (float) ($line['price'] ?? 0));
        $flat = max(0, (float) ($line['discount_flat'] ?? 0));
        $pct = max(0, min(100, (float) ($line['discount_percentage'] ?? 0)));
        $rate = quotationRoundMoney($price - $flat - ($price * $pct / 100));
        if ($rate < 0) {
            $rate = 0.0;
        }
        $amount = (float) round($qty * $rate, 0);
        $gstRate = max(0, (float) ($line['gst_rate'] ?? 0));
        $outLines[] = $line + [
            'qty' => $qty,
            'price' => quotationRoundMoney($price),
            'discount_flat' => quotationRoundMoney($flat),
            'discount_percentage' => quotationRoundMoney($pct),
            'rate' => $rate,
            'amount' => $amount,
            'gst_rate' => quotationRoundMoney($gstRate),
        ];
        $amounts[] = $amount;
    }

    $amountSum = (float) array_sum($amounts);
    $cash = quotationDiscountPart(
        $amountSum,
        (float) ($header['cash_discount_percentage'] ?? 0),
        (float) ($header['cash_discount_amount'] ?? 0)
    );
    $add = quotationDiscountPart(
        $amountSum,
        (float) ($header['additional_discount_percentage'] ?? 0),
        (float) ($header['additional_discount_amount'] ?? 0)
    );
    if ($cash + $add > $amountSum) {
        $add = quotationRoundMoney(max(0, $amountSum - $cash));
    }
    $headerDisc = quotationRoundMoney($cash + $add);
    $shares = array_fill(0, count($amounts), 0.0);
    if ($headerDisc > 0 && $amountSum > 0 && $amounts !== []) {
        $used = 0.0;
        $last = count($amounts) - 1;
        foreach ($amounts as $i => $amt) {
            if ($i === $last) {
                $shares[$i] = quotationRoundMoney($headerDisc - $used);
            } else {
                $shares[$i] = quotationRoundMoney($amt / $amountSum * $headerDisc);
                $used += $shares[$i];
            }
        }
    }

    $taxableSum = 0.0;
    $gstSum = 0.0;
    $subSum = 0.0;
    foreach ($outLines as $i => $line) {
        $taxable = quotationRoundMoney(max(0, $line['amount'] - $shares[$i]));
        $gstAmt = ($applyGst && $line['gst_rate'] > 0)
            ? quotationRoundMoney($taxable * $line['gst_rate'] / 100)
            : 0.0;
        $lineSub = quotationRoundMoney($taxable + $gstAmt);
        $outLines[$i]['taxable_amount'] = $taxable;
        $outLines[$i]['tax_amount'] = $gstAmt;
        $outLines[$i]['line_subtotal'] = $lineSub;
        $taxableSum += $taxable;
        $gstSum += $gstAmt;
        $subSum += $lineSub;
    }

    $taxableSum = quotationRoundMoney($taxableSum);
    $gstSum = $applyGst ? quotationRoundMoney($gstSum) : 0.0;
    $transport = max(0, quotationRoundMoney($header['transport_charges'] ?? 0));
    $freight = max(0, quotationRoundMoney($header['freight_charges'] ?? 0));
    $tcsOn = !empty($header['is_tcs_applicable']);
    $tcs = $tcsOn ? max(0, quotationRoundMoney($header['tcs_amount'] ?? 0)) : 0.0;
    $raw = quotationRoundMoney($taxableSum + $gstSum + $tcs + $transport + $freight);
    $grand = (float) round($raw, 0);

    return [
        'lines' => $outLines,
        'amount_total' => quotationRoundMoney($amountSum),
        'cash_discount_amount' => $cash,
        'additional_discount_amount' => $add,
        'taxable_total' => $taxableSum,
        'tax_total' => $gstSum,
        'tcs_amount' => $tcs,
        'round_off' => quotationRoundMoney($grand - $raw),
        'grand_total' => $grand,
        'line_subtotal_total' => quotationRoundMoney($subSum),
    ];
}

function getQuotationItems($quotationId)
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    $quotationId = (int) $quotationId;
    $rows = [];
    if ($quotationId <= 0) {
        return $rows;
    }
    $res = $conn->query(
        'SELECT product_id, variant_id, product_name, description, hsn, unit, qty, price,
                discount_flat, discount_percentage, rate, amount, gst_rate, tax_amount,
                taxable_amount, line_subtotal
         FROM quotation_items
         WHERE quotation_id = ' . $quotationId . '
         ORDER BY sort_order ASC, id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'product_id'           => (int) ($row['product_id'] ?? 0),
                'variant_id'           => (int) ($row['variant_id'] ?? 0),
                'product_name'         => (string) ($row['product_name'] ?? ''),
                'description'          => (string) ($row['description'] ?? ''),
                'hsn'                  => (string) ($row['hsn'] ?? ''),
                'unit'                 => (string) ($row['unit'] ?? ''),
                'qty'                  => (float) ($row['qty'] ?? 1),
                'price'                => (float) ($row['price'] ?? 0),
                'discount_flat'        => (float) ($row['discount_flat'] ?? 0),
                'discount_percentage'  => (float) ($row['discount_percentage'] ?? 0),
                'rate'                 => (float) ($row['rate'] ?? 0),
                'amount'               => (float) ($row['amount'] ?? 0),
                'gst_rate'             => (float) ($row['gst_rate'] ?? 0),
                'tax_amount'           => (float) ($row['tax_amount'] ?? 0),
                'taxable_amount'       => (float) ($row['taxable_amount'] ?? 0),
                'line_subtotal'        => (float) ($row['line_subtotal'] ?? 0),
            ];
        }
    }
    return $rows;
}

function saveQuotationItems($quotationId, array $data, $userId = 0)
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    $quotationId = (int) $quotationId;
    $userId = (int) $userId;
    if ($quotationId <= 0) {
        return 0.0;
    }

    $conn->query('DELETE FROM quotation_items WHERE quotation_id = ' . $quotationId);

    $productIds = $data['product_id'] ?? [];
    $variantIds = $data['variant_id'] ?? [];
    $descriptions = $data['description'] ?? [];
    $hsns = $data['hsn'] ?? [];
    $units = $data['unit'] ?? [];
    $qtys = $data['qty'] ?? [];
    $prices = $data['price'] ?? [];
    $discFlats = $data['discount_flat'] ?? [];
    $discPcts = $data['discount_percentage'] ?? [];
    $gstRates = $data['gst_rate'] ?? [];
    if (!is_array($productIds)) {
        $productIds = [];
    }

    $productMap = getQuotationProductOptions();
    $quoRow = getQuotationRow($quotationId);
    $applyGst = !isset($data['apply_gst']) || (string) $data['apply_gst'] === '1';
    $draftLines = [];
    $lineMeta = [];

    foreach ($productIds as $i => $pid) {
        $pid = (int) $pid;
        if ($pid <= 0) {
            continue;
        }
        $vid = isset($variantIds[$i]) ? (int) $variantIds[$i] : 0;
        $variantRow = null;
        if ($vid > 0 && isset($productMap[$pid]['variants'])) {
            foreach ($productMap[$pid]['variants'] as $vr) {
                if ((int) $vr['id'] === $vid) {
                    $variantRow = $vr;
                    break;
                }
            }
        }
        $qty = isset($qtys[$i]) ? (float) $qtys[$i] : 1;
        $price = isset($prices[$i]) ? (float) $prices[$i] : 0;
        if ($price <= 0) {
            if ($variantRow !== null && (float) ($variantRow['price'] ?? 0) > 0) {
                $price = (float) $variantRow['price'];
            } elseif (isset($productMap[$pid])) {
                $price = (float) ($productMap[$pid]['price'] ?? 0);
            }
        }
        $gstRate = isset($gstRates[$i]) ? (float) $gstRates[$i] : 0;
        if ($gstRate <= 0 && isset($productMap[$pid])) {
            $gstRate = (float) ($productMap[$pid]['gst_rate'] ?? 0);
        }
        $pName = isset($productMap[$pid])
            ? crmProductOptionLabel($productMap[$pid], $variantRow)
            : '';
        $desc = isset($descriptions[$i]) ? trim((string) $descriptions[$i]) : '';
        if ($desc === '' && isset($productMap[$pid])) {
            $desc = (string) ($productMap[$pid]['description'] ?? '');
        }
        $hsn = isset($hsns[$i]) ? trim((string) $hsns[$i]) : '';
        if ($hsn === '' && isset($productMap[$pid])) {
            $hsn = (string) ($productMap[$pid]['hsn'] ?? '');
        }
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        if ($unit === '' && isset($productMap[$pid])) {
            $unit = (string) ($productMap[$pid]['unit'] ?? '');
        }
        $draftLines[] = [
            'qty' => $qty,
            'price' => $price,
            'discount_flat' => isset($discFlats[$i]) ? (float) $discFlats[$i] : 0,
            'discount_percentage' => isset($discPcts[$i]) ? (float) $discPcts[$i] : 0,
            'gst_rate' => $gstRate,
        ];
        $lineMeta[] = [
            'pid' => $pid,
            'vid' => $vid,
            'name' => $pName,
            'description' => $desc,
            'hsn' => $hsn,
            'unit' => $unit,
        ];
    }

    $transport = isset($data['transport_charges'])
        ? (float) $data['transport_charges']
        : (float) ($quoRow['transport_charges'] ?? 0);
    $freight = isset($data['freight_charges'])
        ? (float) $data['freight_charges']
        : (float) ($quoRow['freight_charges'] ?? 0);
    $calc = quotationCalcDocument($draftLines, [
        'apply_gst' => $applyGst,
        'cash_discount_percentage' => (float) ($data['cash_discount_percentage'] ?? 0),
        'cash_discount_amount' => (float) ($data['cash_discount_amount'] ?? 0),
        'additional_discount_percentage' => (float) ($data['additional_discount_percentage'] ?? 0),
        'additional_discount_amount' => (float) ($data['additional_discount_amount'] ?? 0),
        'is_tcs_applicable' => isset($data['is_tcs_applicable']) && (string) $data['is_tcs_applicable'] === '1',
        'tcs_amount' => (float) ($data['tcs_amount'] ?? 0),
        'transport_charges' => $transport,
        'freight_charges' => $freight,
    ]);

    foreach ($calc['lines'] as $i => $line) {
        $meta = $lineMeta[$i];
        $conn->query(
            'INSERT INTO quotation_items
             (quotation_id, product_id, variant_id, product_name, description, hsn, unit, qty,
              price, discount_flat, discount_percentage, rate, amount, gst_rate, tax_amount,
              taxable_amount, line_subtotal, sort_order, created_by, updated_by)
             VALUES ('
            . $quotationId . ', ' . (int) $meta['pid'] . ', ' . (int) $meta['vid'] . ', \''
            . $conn->real_escape_string((string) $meta['name']) . '\', \''
            . $conn->real_escape_string((string) $meta['description']) . '\', \''
            . $conn->real_escape_string((string) $meta['hsn']) . '\', \''
            . $conn->real_escape_string((string) $meta['unit']) . '\', '
            . number_format((float) $line['qty'], 2, '.', '') . ', '
            . number_format((float) $line['price'], 2, '.', '') . ', '
            . number_format((float) $line['discount_flat'], 2, '.', '') . ', '
            . number_format((float) $line['discount_percentage'], 2, '.', '') . ', '
            . number_format((float) $line['rate'], 2, '.', '') . ', '
            . number_format((float) $line['amount'], 2, '.', '') . ', '
            . number_format((float) $line['gst_rate'], 2, '.', '') . ', '
            . number_format((float) $line['tax_amount'], 2, '.', '') . ', '
            . number_format((float) $line['taxable_amount'], 2, '.', '') . ', '
            . number_format((float) $line['line_subtotal'], 2, '.', '') . ', '
            . (int) $i . ', ' . $userId . ', ' . $userId . ')'
        );
    }

    $cashPct = max(0, min(100, (float) ($data['cash_discount_percentage'] ?? 0)));
    $addPct = max(0, min(100, (float) ($data['additional_discount_percentage'] ?? 0)));
    $tcsFlag = !empty($calc['tcs_amount']) || (isset($data['is_tcs_applicable']) && (string) $data['is_tcs_applicable'] === '1')
        ? 1 : 0;
    if ((float) $calc['tcs_amount'] <= 0) {
        $tcsFlag = 0;
    }
    $conn->query(
        'UPDATE quotation SET subtotal = ' . number_format((float) $calc['amount_total'], 2, '.', '')
        . ', tax_total = ' . number_format((float) $calc['tax_total'], 2, '.', '')
        . ', taxable_total = ' . number_format((float) $calc['taxable_total'], 2, '.', '')
        . ', cash_discount_percentage = ' . number_format($cashPct, 2, '.', '')
        . ', cash_discount_amount = ' . number_format((float) $calc['cash_discount_amount'], 2, '.', '')
        . ', additional_discount_percentage = ' . number_format($addPct, 2, '.', '')
        . ', additional_discount_amount = ' . number_format((float) $calc['additional_discount_amount'], 2, '.', '')
        . ', is_tcs_applicable = ' . $tcsFlag
        . ', tcs_amount = ' . number_format((float) $calc['tcs_amount'], 2, '.', '')
        . ', round_off = ' . number_format((float) $calc['round_off'], 2, '.', '')
        . ', grand_total = ' . number_format((float) $calc['grand_total'], 2, '.', '')
        . ', updated_by = ' . $userId
        . ' WHERE id = ' . $quotationId
    );

    return (float) $calc['grand_total'];
}

function softDeleteQuotation($id)
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    $id = (int) $id;
    $row = getQuotationRow($id);
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE quotation
         SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy . "
         WHERE id = " . (int) $id . " AND status = 'active'"
    );
    $done = $ok && (int) $conn->affected_rows > 0;
    if ($done && $row && !empty($row['quotation_no'])) {
        if (!function_exists('crmDocumentPdfDeleteStored')) {
            require_once __DIR__ . '/document_pdf_helper.php';
        }
        crmDocumentPdfDeleteStored('quotation', (string) $row['quotation_no']);
    }
    return $done;
}

function restoreQuotation($id)
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE quotation
         SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy . "
         WHERE id = " . (int) $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function canAccessQuotationRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'quotation', ['created_by']);
}

/**
 * True when quotation expiry_date is set and is before today (expired).
 * Empty expiry = not expired.
 *
 * @param array|string|null $rowOrDate Quotation row or Y-m-d expiry string
 */
function isQuotationExpired($rowOrDate)
{
    if (is_array($rowOrDate)) {
        $expiry = trim((string) ($rowOrDate['expiry_date'] ?? ''));
    } else {
        $expiry = trim((string) $rowOrDate);
    }
    if ($expiry === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
        return false;
    }
    return $expiry < date('Y-m-d');
}

function saveQuotation(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureQuotationTables($conn);
    if (!function_exists('isQuotationNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    if (!function_exists('parseDateInput') && file_exists(__DIR__ . '/date_helper.php')) {
        require_once __DIR__ . '/date_helper.php';
    }

    $id = (int) $id;
    $userId = (int) $userId;
    $actingUserId = $userId > 0 ? $userId : auditUserId();
    $isUpdate = $id > 0;
    $existing = null;

    $quotationNo = trim((string) ($data['quotation_no'] ?? ''));
    $rawDate = trim((string) ($data['quotation_date'] ?? ''));
    $quotationDate = $rawDate;
    if ($rawDate !== '' && function_exists('parseDateInput')) {
        $parsed = parseDateInput($rawDate);
        if ($parsed) {
            $quotationDate = $parsed;
        }
    }
    if ($quotationDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $quotationDate)) {
        $quotationDate = date('Y-m-d');
    }

    $rawExpiry = trim((string) ($data['expiry_date'] ?? ''));
    $expiryDate = '';
    if ($rawExpiry !== '') {
        if (function_exists('parseDateInput')) {
            $parsedExpiry = parseDateInput($rawExpiry);
            if ($parsedExpiry) {
                $rawExpiry = $parsedExpiry;
            }
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawExpiry)) {
            $expiryDate = $rawExpiry;
        }
    }
    if ($expiryDate !== '' && $expiryDate <= date('Y-m-d')) {
        return ['ok' => false, 'error' => 'Expiry date must be after today.', 'id' => $id];
    }
    $expirySql = $expiryDate !== ''
        ? ("'" . $conn->real_escape_string($expiryDate) . "'")
        : 'NULL';

    $inquiryId = (int) ($data['inquiry_id'] ?? 0);
    $customerId = (int) ($data['customer_id'] ?? 0);
    $transportById = (int) ($data['transport_by_id'] ?? 0);
    $transportDetailsId = (int) ($data['transport_details_id'] ?? 0);
    if ($transportById > 0) {
        $tbRes = $conn->query(
            "SELECT id FROM master_transport_by WHERE id = {$transportById} AND deleted_at IS NULL LIMIT 1"
        );
        if (!$tbRes || !$tbRes->fetch_assoc()) {
            return ['ok' => false, 'error' => 'Selected Transport By not found.', 'id' => $id];
        }
    }
    if ($transportDetailsId > 0) {
        $tdRes = $conn->query(
            "SELECT transport_by_id FROM master_transporter_details WHERE id = {$transportDetailsId} AND deleted_at IS NULL LIMIT 1"
        );
        $tdRow = $tdRes ? $tdRes->fetch_assoc() : null;
        if (!$tdRow) {
            return ['ok' => false, 'error' => 'Selected Transporter Detail not found.', 'id' => $id];
        }
        if ((int) ($tdRow['transport_by_id'] ?? 0) !== $transportById) {
            return ['ok' => false, 'error' => 'Transporter Detail does not belong to the selected Transport By.', 'id' => $id];
        }
    }
    $transportCharges = round((float) ($data['transport_charges'] ?? 0), 2);
    $freightCharges = round((float) ($data['freight_charges'] ?? 0), 2);
    $termsConditionId = (int) ($data['terms_condition_id'] ?? ($data['term_condition_id'] ?? 0));
    if ($termsConditionId > 0) {
        $tcRes = $conn->query(
            "SELECT id FROM master_terms_conditions WHERE id = {$termsConditionId} AND deleted_at IS NULL LIMIT 1"
        );
        if (!$tcRes || !$tcRes->fetch_assoc()) {
            return ['ok' => false, 'error' => 'Selected Terms & Conditions not found.', 'id' => $id];
        }
    }
    $termsConditions = sanitizeQuotationHtml($data['terms_conditions'] ?? ($data['term_and_condition'] ?? ''));
    if ($termsConditions === '' && $termsConditionId > 0) {
        $termsConditions = sanitizeQuotationHtml(getQuotationTermsContent($termsConditionId, $conn));
    }
    $remarks = sanitizeQuotationHtml($data['remarks'] ?? '');
    $regards = sanitizeQuotationHtml($data['regards'] ?? '');

    if ($customerId <= 0) {
        return ['ok' => false, 'error' => 'Please select a Customer.', 'id' => $id];
    }

    if (!function_exists('getCustomerRow')) {
        require_once __DIR__ . '/customer_helper.php';
    }
    $cust = getCustomerRow($customerId);
    if (!$cust || !dbIsStatusActive($cust['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Selected customer not found or inactive.', 'id' => $id];
    }

    $customerName = trim((string) ($cust['customer_name'] ?? ''));
    if ($customerName === '') {
        return ['ok' => false, 'error' => 'Selected customer has no name.', 'id' => $id];
    }
    $companyName = '';
    $gstin = strtoupper(trim((string) ($data['gstin'] ?? '')));
    if ($gstin === '' && $id <= 0) {
        $gstin = strtoupper(trim((string) ($cust['gstin'] ?? '')));
    }
    $applyGst = (!isset($data['apply_gst']) || (string) $data['apply_gst'] === '1') ? 1 : 0;
    $email = trim((string) ($cust['email'] ?? ''));
    $phone = trim((string) ($cust['phone'] ?? ''));
    $whatsapp = trim((string) ($cust['whatsapp'] ?? ''));
    $countryId = (int) ($cust['country_id'] ?? 0);
    if (!function_exists('isIndiaCountryId')) {
        require_once __DIR__ . '/master_helper.php';
    }
    if (!isIndiaCountryId($countryId)) {
        $applyGst = 0;
        $gstin = '';
        $data['apply_gst'] = '0';
    }
    $stateId = (int) ($cust['state_id'] ?? 0);
    $cityId = (int) ($cust['city_id'] ?? 0);
    $areaId = (int) ($cust['area_id'] ?? 0);
    $address = trim((string) ($cust['address'] ?? ''));
    $billingAddress = trim((string) ($data['billing_address'] ?? ''));
    $shippingAddress = trim((string) ($data['shipping_address'] ?? ''));
    if ($billingAddress === '' && $id <= 0) {
        $billingAddress = trim((string) ($cust['billing_address'] ?? ''));
        if ($billingAddress === '') {
            $billingAddress = $address;
        }
    }
    if ($shippingAddress === '' && $id <= 0) {
        $shippingAddress = trim((string) ($cust['shipping_address'] ?? ''));
        if ($shippingAddress === '') {
            $shippingAddress = $billingAddress !== '' ? $billingAddress : $address;
        }
    }
    if ($inquiryId <= 0) {
        $inquiryId = (int) ($cust['inquiry_id'] ?? 0);
    }

    $auto = isQuotationNoAuto();
    if ($id <= 0) {
        if ($auto || $quotationNo === '') {
            $quotationNo = generateQuotationNo($conn);
        }
    } else {
        $existing = getQuotationRow($id);
        if (!$existing) {
            return ['ok' => false, 'error' => 'Quotation not found.', 'id' => $id];
        }
        if ($auto) {
            $quotationNo = (string) ($existing['quotation_no'] ?? $quotationNo);
        } elseif ($quotationNo === '') {
            $quotationNo = (string) ($existing['quotation_no'] ?? '');
        }
    }

    if ($quotationNo === '') {
        return ['ok' => false, 'error' => 'Quotation No is required.', 'id' => $id];
    }

    $dup = $conn->query(
        "SELECT id FROM quotation WHERE quotation_no = '" . $conn->real_escape_string($quotationNo) . "'"
        . ($id > 0 ? ' AND id <> ' . $id : '')
        . ' LIMIT 1'
    );
    if ($dup && $dup->fetch_assoc()) {
        return ['ok' => false, 'error' => 'Quotation No already exists.', 'id' => $id];
    }

    $productIds = $data['product_id'] ?? [];
    if (!is_array($productIds)) {
        $productIds = [];
    }
    $hasItems = false;
    foreach ($productIds as $pid) {
        if ((int) $pid > 0) { $hasItems = true; break; }
    }
    if (!$hasItems) {
        return ['ok' => false, 'error' => 'Please add at least one product item.', 'id' => $id];
    }

    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE quotation SET
                quotation_no = '" . $conn->real_escape_string($quotationNo) . "',
                quotation_date = '" . $conn->real_escape_string($quotationDate) . "',
                expiry_date = " . $expirySql . ",
                inquiry_id = " . $inquiryId . ",
                customer_id = " . $customerId . ",
                customer_name = '" . $conn->real_escape_string($customerName) . "',
                company_name = '" . $conn->real_escape_string($companyName) . "',
                gstin = '" . $conn->real_escape_string($gstin) . "',
                apply_gst = " . $applyGst . ",
                email = '" . $conn->real_escape_string($email) . "',
                phone = '" . $conn->real_escape_string($phone) . "',
                whatsapp = '" . $conn->real_escape_string($whatsapp) . "',
                country_id = " . $countryId . ",
                state_id = " . $stateId . ",
                city_id = " . $cityId . ",
                area_id = " . $areaId . ",
                address = '" . $conn->real_escape_string($address) . "',
                billing_address = '" . $conn->real_escape_string($billingAddress) . "',
                shipping_address = '" . $conn->real_escape_string($shippingAddress) . "',
                transport_by_id = " . $transportById . ",
                transport_details_id = " . $transportDetailsId . ",
                transport_by = " . ($transportById > 0 ? 'NULL' : 'transport_by') . ",
                transporter_detail = " . ($transportDetailsId > 0 ? 'NULL' : 'transporter_detail') . ",
                transport_charges = " . number_format($transportCharges, 2, '.', '') . ",
                freight_charges = " . number_format($freightCharges, 2, '.', '') . ",
                terms_condition_id = " . $termsConditionId . ",
                terms_conditions = '" . $conn->real_escape_string($termsConditions) . "',
                remarks = '" . $conn->real_escape_string($remarks) . "',
                regards = '" . $conn->real_escape_string($regards) . "',
                updated_by = " . $actingUserId . "
             WHERE id = " . $id
        );
        if (!$ok) {
            return ['ok' => false, 'error' => 'Failed to update quotation.', 'id' => $id];
        }
    } else {
        $ok = $conn->query(
            "INSERT INTO quotation
             (quotation_no, quotation_date, expiry_date, inquiry_id, customer_id, customer_name, company_name, gstin, apply_gst,
              email, phone, whatsapp, country_id, state_id, city_id, area_id, address,
              billing_address, shipping_address, transport_by_id, transport_details_id,
              transport_charges, freight_charges, terms_condition_id, terms_conditions, remarks, regards,
              subtotal, grand_total, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($quotationNo) . "',
                '" . $conn->real_escape_string($quotationDate) . "',
                " . $expirySql . ",
                " . $inquiryId . ",
                " . $customerId . ",
                '" . $conn->real_escape_string($customerName) . "',
                '" . $conn->real_escape_string($companyName) . "',
                '" . $conn->real_escape_string($gstin) . "',
                " . $applyGst . ",
                '" . $conn->real_escape_string($email) . "',
                '" . $conn->real_escape_string($phone) . "',
                '" . $conn->real_escape_string($whatsapp) . "',
                " . $countryId . ",
                " . $stateId . ",
                " . $cityId . ",
                " . $areaId . ",
                '" . $conn->real_escape_string($address) . "',
                '" . $conn->real_escape_string($billingAddress) . "',
                '" . $conn->real_escape_string($shippingAddress) . "',
                " . $transportById . ",
                " . $transportDetailsId . ",
                " . number_format($transportCharges, 2, '.', '') . ",
                " . number_format($freightCharges, 2, '.', '') . ",
                " . $termsConditionId . ",
                '" . $conn->real_escape_string($termsConditions) . "',
                '" . $conn->real_escape_string($remarks) . "',
                '" . $conn->real_escape_string($regards) . "',
                0, 0, 'active',
                " . $actingUserId . ",
                " . $actingUserId . "
             )"
        );
        if (!$ok) {
            return ['ok' => false, 'error' => 'Failed to create quotation.', 'id' => 0];
        }
        $id = (int) $conn->insert_id;
    }

    $total = saveQuotationItems($id, $data, $actingUserId);

    if ($gstin !== '' && $customerId > 0) {
        $conn->query(
            "UPDATE customers SET gstin = '" . $conn->real_escape_string($gstin) . "', updated_by = " . $actingUserId
            . ' WHERE id = ' . $customerId
        );
    }

    if ($id > 0 && $quotationNo !== '') {
        if (!function_exists('crmDocumentPdfRefreshAfterSave')) {
            require_once __DIR__ . '/document_pdf_helper.php';
        }
        if ($isUpdate && is_array($existing) && !empty($existing['quotation_no'])
            && (string) $existing['quotation_no'] !== $quotationNo) {
            crmDocumentPdfDeleteStored('quotation', (string) $existing['quotation_no']);
        }
        $pdfPath = crmDocumentPdfRefreshAfterSave('quotation', $id, true);
        $pdfRel = $pdfPath !== '' ? crmDocumentPdfRelPath($pdfPath) : '';
        $conn->query(
            'UPDATE quotation SET pdf_url = '
            . ($pdfRel !== '' ? ("'" . $conn->real_escape_string($pdfRel) . "'") : 'NULL')
            . ' WHERE id = ' . $id
        );
    }

    if (!$isUpdate && $id > 0) {
        $qCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'quotation') : [];
        if (!in_array('sales_status_id', $qCols, true)) {
            @$conn->query("ALTER TABLE quotation ADD COLUMN sales_status_id INT DEFAULT 0");
        }
        $pendSid = quotationResolveStatusId($conn, 'pending');
        if ($pendSid > 0) {
            @$conn->query("UPDATE quotation SET sales_status_id = {$pendSid} WHERE id = {$id} AND (sales_status_id IS NULL OR sales_status_id = 0)");
        }
    }

    return [
        'ok'          => true,
        'id'          => $id,
        'quotation_no'=> $quotationNo,
        'grand_total' => $total,
    ];
}

function quotationResolveStatusId($conn, $keyword)
{
    $kw = $conn->real_escape_string(strtolower(trim((string) $keyword)));
    $res = @$conn->query(
        "SELECT id FROM master_sales_statuses
         WHERE status = 'active' AND LOWER(TRIM(name)) LIKE '%{$kw}%'
         ORDER BY (IFNULL(sales_type, '') = 'quotation') DESC, id ASC LIMIT 1"
    );
    if ($res && ($r = $res->fetch_assoc())) {
        return (int) ($r['id'] ?? 0);
    }
    return 0;
}

function quotationAjaxListJson()
{
    if (!function_exists('formatCrmMoney')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $conn = getDBConnection();
    ensureQuotationTables($conn);

    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = function_exists('canAccess') ? canAccess('quotation', 'delete') : false;
    $canEdit = function_exists('canAccess') ? canAccess('quotation', 'edit') : false;
    $canView = function_exists('canAccess') ? canAccess('quotation', 'view') : false;
    $canAddOrder = function_exists('canAccess') ? canAccess('sales_orders', 'add') : false;
    $orderGenSid = quotationResolveStatusId($conn, 'order generat');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }

    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "q.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "q.status = 'inactive'";
    }

    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (!isAdmin()) {
        $hasAllData = function_exists('canAccess') && canAccess('quotation', 'all_data');
        if (!$hasAllData) {
            $hasPersonalData = function_exists('canAccess') && canAccess('quotation', 'personal_data');
            if ($hasPersonalData) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('q.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }

    $whereBase = $where;

    if ($q !== '') {
        $likeEsc = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(q.quotation_no LIKE '{$likeEsc}' OR q.customer_name LIKE '{$likeEsc}' OR q.company_name LIKE '{$likeEsc}' OR q.phone LIKE '{$likeEsc}' OR q.email LIKE '{$likeEsc}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }

    $joinFrom = 'quotation q LEFT JOIN inquiries i ON i.id = q.inquiry_id';
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'q.*, i.inquiry_no, (SELECT COUNT(*) FROM quotation_items qi WHERE qi.quotation_id = q.id) AS item_count',
        $joinFrom . ' WHERE ' . $whereSql,
        'q.id DESC',
        $dt,
        $joinFrom . ' WHERE ' . $whereBaseSql
    );

    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = $row['quotation_no'] ?: ('#' . $id);
            $viewUrl = app_url('quotation/view.php?id=' . $id);
            $editUrl = app_url('quotation/edit.php?id=' . $id);
            $delUrl = app_url('quotation/delete.php?id=' . $id);
            $escLabel = htmlspecialchars((string) $label);

            $isExpired = isQuotationExpired($row);
            $menuItems = '';
            if ($isActive && !$isExpired) {
                if ($canEdit) {
                    $menuItems .= '<a href="' . htmlspecialchars($editUrl) . '" class="crm-action-item" role="menuitem">'
                        . '<i class="fa-solid fa-pen"></i><span>Edit</span></a>';
                }
            }
            if ($canView) {
                $menuItems .= '<a href="' . htmlspecialchars($viewUrl) . '" class="crm-action-item" role="menuitem">'
                    . '<i class="fa-solid fa-eye"></i><span>View</span></a>';
            }
            $approvedFlag = (int) ($row['is_approved'] ?? 0);
            $isApproved = $approvedFlag > 0;
            $isOrderGenerated = $orderGenSid > 0 && (
                $approvedFlag === $orderGenSid
                || (int) ($row['sales_status_id'] ?? 0) === $orderGenSid
            );
            if ($isActive && !$isExpired && !$isApproved && $canEdit) {
                $approveUrl = app_url('quotation/approve.php?id=' . $id);
                $menuItems .= '<a href="' . htmlspecialchars($approveUrl) . '" class="crm-action-item" role="menuitem">'
                    . '<i class="fa-solid fa-check-circle"></i><span>Approval</span></a>';
            }
            if ($isActive && !$isExpired && $isApproved && !$isOrderGenerated && $canAddOrder) {
                $orderUrl = app_url('sales_orders/add.php?quotation_id=' . $id);
                $menuItems .= '<a href="' . htmlspecialchars($orderUrl) . '" class="crm-action-item" role="menuitem">'
                    . '<i class="fa-solid fa-cart-plus"></i><span>Order Generated</span></a>';
            }
            if ($isActive) {
                if ($canDelete) {
                    $menuItems .= '<a href="' . htmlspecialchars($delUrl) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $escLabel . '" role="menuitem">'
                        . '<i class="fa-solid fa-trash"></i><span>Delete</span></a>';
                }
            }
            if ($canView) {
                $printUrl = app_url('quotation/print.php?id=' . $id);
                $menuItems .= '<a href="' . htmlspecialchars($printUrl) . '" class="crm-action-item" role="menuitem" target="_blank">'
                    . '<i class="fa-solid fa-print"></i><span>Print</span></a>';
            }
            if ($menuItems === '') {
                $actions = '<span class="crm-cell-empty">—</span>';
            } else {
                $actions = '<div class="crm-action-menu">'
                    . '<button type="button" class="crm-action-dots" title="Actions" aria-label="Actions" aria-expanded="false" aria-haspopup="true">'
                    . '<i class="fa-solid fa-ellipsis-vertical"></i></button>'
                    . '<div class="crm-action-dropdown" role="menu" hidden>' . $menuItems . '</div></div>';
            }

            $qDate = (string) ($row['quotation_date'] ?? '');
            $qDateDisp = ($qDate !== '' && strtotime($qDate)) ? date('d-m-Y', strtotime($qDate)) : '—';
            $qExpiry = (string) ($row['expiry_date'] ?? '');
            $qExpiryDisp = ($qExpiry !== '' && strtotime($qExpiry)) ? date('d-m-Y', strtotime($qExpiry)) : '—';
            $inqNo = trim((string) ($row['inquiry_no'] ?? ''));
            $inqCell = $inqNo !== ''
                ? '<a class="crm-link" href="' . htmlspecialchars(app_url('inquiry/view.php?id=' . (int) $row['inquiry_id'])) . '">'
                    . '<span class="code-badge">' . htmlspecialchars($inqNo) . '</span></a>'
                : '<span class="crm-cell-empty">—</span>';

            $custName = trim((string) ($row['customer_name'] ?? ''));
            $companyName = trim((string) ($row['company_name'] ?? ''));
            $phoneText = trim((string) ($row['phone'] ?? ''));
            $custParts = [];
            if ($custName !== '') {
                $custParts[] = '<span class="crm-name-cell">' . htmlspecialchars($custName) . '</span>';
            }
            if ($companyName !== '') {
                $custParts[] = '<span class="crm-company-cell">' . htmlspecialchars($companyName) . '</span>';
            }
            if ($phoneText !== '') {
                $custParts[] = '<span class="crm-phone-cell"><i class="fa-solid fa-phone"></i>'
                    . htmlspecialchars($phoneText) . '</span>';
            }
            $customerCell = $custParts === []
                ? '<span class="crm-cell-empty">—</span>'
                : '<div class="crm-customer-company-cell">' . implode(' ', $custParts) . '</div>';

            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars((string) $row['quotation_no']) . '</span>',
                htmlspecialchars($qDateDisp),
                htmlspecialchars($qExpiryDisp),
                $inqCell,
                (static function () use ($conn, $isApproved, $row) {
                    static $ssMap = null;
                    if ($ssMap === null) {
                        $ssMap = [];
                        $ssRes = @$conn->query("SELECT id, name, color, text_color FROM master_sales_statuses WHERE status = 'active' ORDER BY id DESC");
                        if ($ssRes) {
                            while ($sr = $ssRes->fetch_assoc()) {
                                $ssMap[strtolower(trim((string) ($sr['name'] ?? '')))] = $sr;
                                $ssMap[(int) ($sr['id'] ?? 0)] = $sr;
                            }
                        }
                    }
                    $label = $isApproved ? 'Approved' : 'Pending';
                    $sid = (int) ($row['sales_status_id'] ?? 0);
                    $st = $sid > 0 && isset($ssMap[$sid]) ? $ssMap[$sid] : ($ssMap[strtolower($label)] ?? ($isApproved ? ($ssMap['approval'] ?? null) : null));
                    $bg = $st && !empty($st['color']) ? $st['color'] : ($isApproved ? '#dcfce7' : '#fef3c7');
                    $fg = $st && !empty($st['text_color']) ? $st['text_color'] : ($isApproved ? '#166534' : '#92400e');
                    $txt = $st && !empty($st['name']) ? $st['name'] : $label;
                    return '<span class="crm-badge" style="display:inline-block;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:600;line-height:1.3;background:' . htmlspecialchars($bg) . ' !important;color:' . htmlspecialchars($fg) . ' !important;">' . htmlspecialchars($txt) . '</span>';
                })(),
                $customerCell,
                '<span class="crm-badge">' . (int) ($row['item_count'] ?? 0) . '</span>',
                '<strong>' . htmlspecialchars(formatCrmMoney($row['grand_total'] ?? 0, (int) ($row['country_id'] ?? 0))) . '</strong>',
                $actions,
            ];
        }
    }

    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}
