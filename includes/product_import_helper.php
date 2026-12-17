<?php
/**
 * Product CSV Import — headers match Product add form (no attachment / image).
 */
require_once __DIR__ . '/dbsync.php';
require_once __DIR__ . '/masters_config.php';
require_once __DIR__ . '/master_helper.php';

/** CSV column keys (order used in demo file). */
function productImportCsvHeaders()
{
    return [
        'product_category',
        'product_sub_category',
        'product_name',
        'product_tax',
        'order_unit',
        'hsn',
        'min_stock',
        'max_stock',
        'video_link',
        'variant_name',
        'variant_code',
        'variant_description',
        'variant_weight',
        'variant_price',
        'variant_min_stock',
        'variant_max_stock',
        'including_gst',
    ];
}

/** Human labels for UI / notes (same order as headers). */
function productImportCsvLabels()
{
    return [
        'Product Category',
        'Product Sub Category',
        'Product Name',
        'Product Tax',
        'Order Unit',
        'HSN Code',
        'Min Stock',
        'Max Stock',
        'Video Link',
        'Variant Name',
        'Variant Code',
        'Variant Description',
        'Variant Weight',
        'Variant Price',
        'Variant Min Stock',
        'Variant Max Stock',
        'Including GST (0/1)',
    ];
}

/** Demo CSV rows (sample data — names must exist in masters for a real import). */
function productImportDemoRows()
{
    return [
        [
            'Electronics', 'Mobile Accessories', 'Demo Widget Pro', 'GST 18%', 'PCS',
            '85171200', '0', '0', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'Without Variant', 'DWP-001', 'Standard model', '0.250', '999.00', '10', '100', '0',
        ],
        [
            'Electronics', 'Mobile Accessories', 'Demo Multi Variant Pack', 'GST 18%', 'PCS',
            '85171200', '0', '0', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'Small', 'DMV-S', 'Small size', '0.100', '499.00', '5', '50', '0',
        ],
        [
            'Electronics', 'Mobile Accessories', 'Demo Multi Variant Pack', 'GST 18%', 'PCS',
            '85171200', '0', '0', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'Large', 'DMV-L', 'Large size', '0.200', '799.00', '5', '50', '1',
        ],
    ];
}

function productImportBuildDemoCsv()
{
    $out = fopen('php://temp', 'r+');
    // UTF-8 BOM for Excel
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, productImportCsvHeaders());
    foreach (productImportDemoRows() as $row) {
        fputcsv($out, $row);
    }
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return is_string($csv) ? $csv : '';
}

function productImportNormalizeHeader($h)
{
    $h = strtolower(trim((string) $h));
    $h = preg_replace('/^\xEF\xBB\xBF/', '', $h);
    $h = str_replace([' ', '-'], '_', $h);
    $aliases = [
        'category'              => 'product_category',
        'product_category_name' => 'product_category',
        'sub_category'          => 'product_sub_category',
        'subcategory'           => 'product_sub_category',
        'product_subcategory'   => 'product_sub_category',
        'name'                  => 'product_name',
        'product'               => 'product_name',
        'tax'                   => 'product_tax',
        'unit'                  => 'order_unit',
        'order_unit_name'       => 'order_unit',
        'hsn_code'              => 'hsn',
        'min_stock_qty'         => 'min_stock',
        'max_stock_qty'         => 'max_stock',
        'product_min_stock'     => 'min_stock',
        'product_max_stock'     => 'max_stock',
        'video'                 => 'video_link',
        'video_url'             => 'video_link',
        'product_video'         => 'video_link',
        'product_video_link'    => 'video_link',
        'including_gst'         => 'including_gst',
        'inc_gst'               => 'including_gst',
    ];
    return $aliases[$h] ?? $h;
}

function productImportBool($v)
{
    $s = strtolower(trim((string) $v));
    if ($s === '' || $s === '0' || $s === 'no' || $s === 'n' || $s === 'false') {
        return 0;
    }
    if ($s === '1' || $s === 'yes' || $s === 'y' || $s === 'true') {
        return 1;
    }
    return ((int) $v) ? 1 : 0;
}

/**
 * Find active master row id by name (case-insensitive).
 * Optional parent column filter (e.g. subcategory under category).
 */
function productImportFindMasterId($table, $name, $parentCol = '', $parentId = 0)
{
    $name = trim((string) $name);
    if ($name === '') {
        return 0;
    }
    $conn = getDBConnection();
    $table = resolveMasterTableName($table);
    if ($table === '' || !dbTableExists($conn, $table)) {
        return 0;
    }
    $esc = $conn->real_escape_string($name);
    $sql = "SELECT id FROM `{$table}` WHERE status = 'active' AND LOWER(TRIM(name)) = LOWER('{$esc}')";
    $parentCol = preg_replace('/[^a-z0-9_]/', '', (string) $parentCol);
    if ($parentCol !== '' && $parentId > 0) {
        $sql .= ' AND `' . $parentCol . '` = ' . (int) $parentId;
    }
    $sql .= ' ORDER BY id ASC LIMIT 1';
    $res = $conn->query($sql);
    $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    return $row ? (int) $row['id'] : 0;
}

/** Extract tax % from labels like "GST 18%", "18", "IGST 12". */
function productImportParseTaxRate($name)
{
    if (preg_match('/(\d+(?:\.\d+)?)/', (string) $name, $m)) {
        return (float) $m[1];
    }
    return 0.0;
}

/**
 * Find master by name, or create it when missing, then return id for product FK.
 *
 * @param string $masterKey product_categories|product_subcategories|product_tax|units|product_variant_masters
 * @param string $name
 * @param array  $extra Extra fields for create (e.g. product_category_id, rate)
 * @return array{id:int,created:bool,error:string}
 */
function productImportFindOrCreateMaster($masterKey, $name, array $extra = [])
{
    static $cache = [];

    $name = trim((string) $name);
    if ($name === '') {
        return ['id' => 0, 'created' => false, 'error' => 'Name is required.'];
    }

    $masterKey = (string) $masterKey;
    $parentCol = '';
    $parentId = 0;
    if ($masterKey === 'product_subcategories') {
        $parentCol = 'product_category_id';
        $parentId = (int) ($extra['product_category_id'] ?? 0);
        if ($parentId <= 0) {
            return ['id' => 0, 'created' => false, 'error' => 'Product Category is required before subcategory.'];
        }
    }

    $cacheKey = strtolower($masterKey) . '|' . strtolower($name) . '|' . $parentCol . '|' . $parentId;
    if (isset($cache[$cacheKey]) && (int) $cache[$cacheKey] > 0) {
        return ['id' => (int) $cache[$cacheKey], 'created' => false, 'error' => ''];
    }

    $existingId = productImportFindMasterId($masterKey, $name, $parentCol, $parentId);
    if ($existingId > 0) {
        $cache[$cacheKey] = $existingId;
        return ['id' => $existingId, 'created' => false, 'error' => ''];
    }

    $cfg = getMasterConfig($masterKey);
    if (!$cfg) {
        return ['id' => 0, 'created' => false, 'error' => 'Master config missing: ' . $masterKey];
    }

    $data = ['name' => $name];
    if ($masterKey === 'product_subcategories') {
        $data['product_category_id'] = $parentId;
    }
    if ($masterKey === 'product_tax') {
        $rate = isset($extra['rate']) ? (float) $extra['rate'] : productImportParseTaxRate($name);
        if ($rate <= 0) {
            return [
                'id'      => 0,
                'created' => false,
                'error'   => 'Product Tax "' . $name . '" not found and rate could not be detected (use e.g. GST 18%).',
            ];
        }
        $data['rate'] = $rate;
    }

    $err = validateMasterData($cfg, $data, 0);
    if ($err !== '') {
        return ['id' => 0, 'created' => false, 'error' => $err];
    }

    $result = saveMasterRow($cfg, $data, 0);
    if (empty($result['ok']) || (int) ($result['id'] ?? 0) <= 0) {
        return [
            'id'      => 0,
            'created' => false,
            'error'   => 'Could not create ' . ($cfg['singular'] ?? $masterKey) . ' "' . $name . '": '
                . (string) ($result['error'] ?? 'Unknown error'),
        ];
    }

    $newId = (int) $result['id'];
    $cache[$cacheKey] = $newId;
    return ['id' => $newId, 'created' => true, 'error' => ''];
}

function productImportProductNameExists($name)
{
    $name = trim((string) $name);
    if ($name === '') {
        return false;
    }
    $conn = getDBConnection();
    $esc = $conn->real_escape_string($name);
    $res = $conn->query(
        "SELECT id FROM master_products
         WHERE status = 'active' AND LOWER(TRIM(name)) = LOWER('{$esc}')
         LIMIT 1"
    );
    return (bool) ($res && $res->fetch_assoc());
}

/**
 * Parse uploaded CSV into associative rows.
 * @return array{ok:bool,error?:string,rows?:array<int,array<string,string>>}
 */
function productImportParseCsvFile($tmpPath)
{
    if (!is_string($tmpPath) || $tmpPath === '' || !is_readable($tmpPath)) {
        return ['ok' => false, 'error' => 'Could not read uploaded file.'];
    }
    $fh = fopen($tmpPath, 'rb');
    if (!$fh) {
        return ['ok' => false, 'error' => 'Could not open uploaded file.'];
    }
    $headerRaw = fgetcsv($fh);
    if (!is_array($headerRaw) || $headerRaw === []) {
        fclose($fh);
        return ['ok' => false, 'error' => 'CSV header row is missing.'];
    }
    $map = [];
    foreach ($headerRaw as $i => $h) {
        $key = productImportNormalizeHeader($h);
        if ($key !== '') {
            $map[(int) $i] = $key;
        }
    }
    $required = ['product_category', 'product_sub_category', 'product_name', 'product_tax', 'order_unit'];
    $have = array_values($map);
    foreach ($required as $req) {
        if (!in_array($req, $have, true)) {
            fclose($fh);
            return [
                'ok'    => false,
                'error' => 'CSV missing required column: ' . $req . '. Download the demo file for the correct format.',
            ];
        }
    }

    $rows = [];
    $lineNo = 1;
    while (($cols = fgetcsv($fh)) !== false) {
        $lineNo++;
        if (!is_array($cols)) {
            continue;
        }
        // Skip empty lines
        $allEmpty = true;
        foreach ($cols as $c) {
            if (trim((string) $c) !== '') {
                $allEmpty = false;
                break;
            }
        }
        if ($allEmpty) {
            continue;
        }
        $row = ['_line' => (string) $lineNo];
        foreach ($map as $i => $key) {
            $row[$key] = isset($cols[$i]) ? trim((string) $cols[$i]) : '';
        }
        $rows[] = $row;
    }
    fclose($fh);

    if ($rows === []) {
        return ['ok' => false, 'error' => 'CSV has no data rows.'];
    }
    return ['ok' => true, 'rows' => $rows];
}

/**
 * Group CSV rows into products (same category + subcategory + name = one product, many variants).
 */
function productImportGroupRows(array $rows)
{
    $groups = [];
    foreach ($rows as $row) {
        $cat = trim((string) ($row['product_category'] ?? ''));
        $sub = trim((string) ($row['product_sub_category'] ?? ''));
        $name = trim((string) ($row['product_name'] ?? ''));
        $key = strtolower($cat) . '|' . strtolower($sub) . '|' . strtolower($name);
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'product_category'     => $cat,
                'product_sub_category' => $sub,
                'product_name'         => $name,
                'product_tax'          => trim((string) ($row['product_tax'] ?? '')),
                'order_unit'           => trim((string) ($row['order_unit'] ?? '')),
                'hsn'                  => trim((string) ($row['hsn'] ?? '')),
                'min_stock'            => trim((string) ($row['min_stock'] ?? '0')),
                'max_stock'            => trim((string) ($row['max_stock'] ?? '0')),
                'video_link'           => trim((string) ($row['video_link'] ?? '')),
                'lines'                => [],
                'variants'             => [],
            ];
        }
        if (trim((string) ($groups[$key]['video_link'] ?? '')) === '' && trim((string) ($row['video_link'] ?? '')) !== '') {
            $groups[$key]['video_link'] = trim((string) $row['video_link']);
        }
        $groups[$key]['lines'][] = (int) ($row['_line'] ?? 0);
        $vName = trim((string) ($row['variant_name'] ?? ''));
        if ($vName === '') {
            $vName = 'Without Variant';
        }
        $groups[$key]['variants'][] = [
            'variant_name'        => $vName,
            'variant_code'        => trim((string) ($row['variant_code'] ?? '')),
            'variant_description' => trim((string) ($row['variant_description'] ?? '')),
            'variant_weight'      => trim((string) ($row['variant_weight'] ?? '0')),
            'variant_price'       => trim((string) ($row['variant_price'] ?? '0')),
            'variant_min_stock'   => trim((string) ($row['variant_min_stock'] ?? '0')),
            'variant_max_stock'   => trim((string) ($row['variant_max_stock'] ?? '0')),
            'including_gst'       => productImportBool($row['including_gst'] ?? 0),
            '_line'               => (int) ($row['_line'] ?? 0),
        ];
    }
    return array_values($groups);
}

/**
 * Import grouped products. Returns summary + per-row errors.
 *
 * @return array{ok:bool,imported:int,skipped:int,errors:array<int,string>,message:string}
 */
function productImportRun(array $csvRows)
{
    $master = getMasterConfig('products');
    if (!$master) {
        return [
            'ok'       => false,
            'imported' => 0,
            'skipped'  => 0,
            'errors'   => ['Product master config not found.'],
            'message'  => 'Product master config not found.',
        ];
    }

    ensureMasterTables();
    $conn = getDBConnection();
    $groups = productImportGroupRows($csvRows);
    $imported = 0;
    $skipped = 0;
    $errors = [];
    $notes = [];

    foreach ($groups as $g) {
        $lineHint = $g['lines'] !== [] ? ('Row ' . implode(',', $g['lines']) . ': ') : '';
        $name = trim((string) ($g['product_name'] ?? ''));
        if ($name === '') {
            $errors[] = $lineHint . 'Product Name is required.';
            $skipped++;
            continue;
        }
        if (productImportProductNameExists($name)) {
            $errors[] = $lineHint . 'Product "' . $name . '" already exists — skipped.';
            $skipped++;
            continue;
        }

        $catName = trim((string) ($g['product_category'] ?? ''));
        $subName = trim((string) ($g['product_sub_category'] ?? ''));
        $taxName = trim((string) ($g['product_tax'] ?? ''));
        $unitNameIn = trim((string) ($g['order_unit'] ?? ''));

        if ($catName === '' || $subName === '' || $taxName === '' || $unitNameIn === '') {
            $errors[] = $lineHint . 'Category, Sub Category, Product Tax and Order Unit are required.';
            $skipped++;
            continue;
        }

        // Masters: use existing id, or create then store new id on product
        $catRes = productImportFindOrCreateMaster('product_categories', $catName);
        if ((int) ($catRes['id'] ?? 0) <= 0) {
            $errors[] = $lineHint . ((string) ($catRes['error'] ?? 'Product Category failed.'));
            $skipped++;
            continue;
        }
        $catId = (int) $catRes['id'];
        if (!empty($catRes['created'])) {
            $notes[] = $lineHint . 'Created Product Category "' . $catName . '".';
        }

        $subRes = productImportFindOrCreateMaster('product_subcategories', $subName, [
            'product_category_id' => $catId,
        ]);
        if ((int) ($subRes['id'] ?? 0) <= 0) {
            $errors[] = $lineHint . ((string) ($subRes['error'] ?? 'Product Sub Category failed.'));
            $skipped++;
            continue;
        }
        $subId = (int) $subRes['id'];
        if (!empty($subRes['created'])) {
            $notes[] = $lineHint . 'Created Product Sub Category "' . $subName . '".';
        }

        $taxRes = productImportFindOrCreateMaster('product_tax', $taxName);
        if ((int) ($taxRes['id'] ?? 0) <= 0) {
            $errors[] = $lineHint . ((string) ($taxRes['error'] ?? 'Product Tax failed.'));
            $skipped++;
            continue;
        }
        $taxId = (int) $taxRes['id'];
        if (!empty($taxRes['created'])) {
            $notes[] = $lineHint . 'Created Product Tax "' . $taxName . '".';
        }

        $unitRes = productImportFindOrCreateMaster('units', $unitNameIn);
        if ((int) ($unitRes['id'] ?? 0) <= 0) {
            $errors[] = $lineHint . ((string) ($unitRes['error'] ?? 'Order Unit failed.'));
            $skipped++;
            continue;
        }
        $unitId = (int) $unitRes['id'];
        if (!empty($unitRes['created'])) {
            $notes[] = $lineHint . 'Created Order Unit "' . $unitNameIn . '".';
        }

        $unitName = $unitNameIn;
        $uRes = $conn->query(
            'SELECT name FROM master_units WHERE id = ' . (int) $unitId . " AND status = 'active' LIMIT 1"
        );
        if ($uRes && ($uRow = $uRes->fetch_assoc())) {
            $unitName = trim((string) ($uRow['name'] ?? $unitNameIn));
        }

        $gstRate = 0.0;
        $tRes = $conn->query(
            'SELECT rate FROM master_product_tax WHERE id = ' . (int) $taxId . " AND status = 'active' LIMIT 1"
        );
        if ($tRes && ($tRow = $tRes->fetch_assoc())) {
            $gstRate = (float) ($tRow['rate'] ?? 0);
        }

        $variants = $g['variants'] ?? [];
        if ($variants === []) {
            $variants[] = [
                'variant_name'        => 'Without Variant',
                'variant_code'        => '',
                'variant_description' => '',
                'variant_weight'      => '0',
                'variant_price'       => '0',
                'variant_min_stock'   => '0',
                'variant_max_stock'   => '0',
                'including_gst'       => 0,
            ];
        }

        // Deduplicate variant names within product; also ensure variant master exists
        $seenV = [];
        $variantPost = [
            'variant_id'            => [],
            'variant_master_id'     => [],
            'variant_name'          => [],
            'variant_code'          => [],
            'variant_description'   => [],
            'variant_weight'        => [],
            'variant_price'         => [],
            'variant_min_stock'     => [],
            'variant_max_stock'     => [],
            'variant_including_gst' => [],
        ];
        foreach ($variants as $v) {
            $vn = trim((string) ($v['variant_name'] ?? 'Without Variant'));
            $vk = strtolower($vn);
            if (isset($seenV[$vk])) {
                $errors[] = $lineHint . 'Duplicate variant "' . $vn . '" in product "' . $name . '" — ignored.';
                continue;
            }
            $seenV[$vk] = true;

            $vmRes = productImportFindOrCreateMaster('product_variant_masters', $vn);
            if ((int) ($vmRes['id'] ?? 0) <= 0) {
                $errors[] = $lineHint . ((string) ($vmRes['error'] ?? ('Variant master "' . $vn . '" failed.')));
                continue;
            }
            if (!empty($vmRes['created'])) {
                $notes[] = $lineHint . 'Created Product Variant master "' . $vn . '".';
            }

            $variantPost['variant_id'][] = 0;
            $variantPost['variant_master_id'][] = (int) ($vmRes['id'] ?? 0);
            $variantPost['variant_name'][] = $vn;
            $variantPost['variant_code'][] = (string) ($v['variant_code'] ?? '');
            $variantPost['variant_description'][] = (string) ($v['variant_description'] ?? '');
            $variantPost['variant_weight'][] = (string) ($v['variant_weight'] ?? '0');
            $variantPost['variant_price'][] = (string) ($v['variant_price'] ?? '0');
            $variantPost['variant_min_stock'][] = (string) ($v['variant_min_stock'] ?? '0');
            $variantPost['variant_max_stock'][] = (string) ($v['variant_max_stock'] ?? '0');
            $variantPost['variant_including_gst'][] = (int) ($v['including_gst'] ?? 0);
        }

        if ($variantPost['variant_name'] === []) {
            $errors[] = $lineHint . 'No valid variants for product "' . $name . '".';
            $skipped++;
            continue;
        }

        $vErr = validateProductVariantsGrid($variantPost);
        if ($vErr !== '') {
            $errors[] = $lineHint . $vErr;
            $skipped++;
            continue;
        }

        $firstPrice = (float) ($variantPost['variant_price'][0] ?? 0);
        $firstCode = (string) ($variantPost['variant_code'][0] ?? '');

        $data = [
            'product_category_id'    => $catId,
            'product_subcategory_id' => $subId,
            'name'                   => $name,
            'product_tax_id'         => $taxId,
            'order_unit_id'          => $unitId,
            'display_unit_id'        => $unitId,
            'unit'                   => $unitName,
            'hsn'                    => (string) ($g['hsn'] ?? ''),
            'min_stock_qty'          => (float) ($g['min_stock'] ?? 0),
            'max_stock_qty'          => (float) ($g['max_stock'] ?? 0),
            'video_link'             => (string) ($g['video_link'] ?? ''),
            'gst_rate'               => $gstRate,
            'price'                  => $firstPrice,
            'code'                   => $firstCode,
            'attachment'             => '',
            // status is appended by saveMasterRow — do not pass here
        ];

        $err = validateMasterData($master, $data, 0);
        if ($err !== '') {
            $errors[] = $lineHint . $err;
            $skipped++;
            continue;
        }

        $result = saveMasterRow($master, $data, 0);
        if (empty($result['ok'])) {
            $errors[] = $lineHint . 'Save failed for "' . $name . '": ' . (string) ($result['error'] ?? 'Unknown error');
            $skipped++;
            continue;
        }

        $productId = (int) ($result['id'] ?? 0);
        if ($productId > 0) {
            saveProductVariantsGrid($conn, $productId, $variantPost);
            $vFirst = $conn->query(
                'SELECT code, price FROM master_product_variants
                 WHERE product_id = ' . $productId . " AND status = 'active'
                 ORDER BY sort_order ASC, id ASC LIMIT 1"
            );
            if ($vFirst && ($vr = $vFirst->fetch_assoc())) {
                $codeEsc = $conn->real_escape_string(trim((string) ($vr['code'] ?? '')));
                $priceSql = number_format((float) ($vr['price'] ?? 0), 2, '.', '');
                $conn->query(
                    "UPDATE master_products SET code = '{$codeEsc}', price = {$priceSql}, updated_by = "
                    . (int) auditUserId() . ' WHERE id = ' . $productId
                );
            }
        }
        $imported++;
    }

    $msg = $imported . ' product' . ($imported === 1 ? '' : 's') . ' imported';
    if ($skipped > 0) {
        $msg .= ', ' . $skipped . ' skipped';
    }
    $msg .= '.';

    return [
        'ok'       => $imported > 0 || $skipped === 0,
        'imported' => $imported,
        'skipped'  => $skipped,
        'errors'   => $errors,
        'notes'    => $notes,
        'message'  => $msg,
    ];
}
