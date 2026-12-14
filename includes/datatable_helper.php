<?php
/**
 * DataTables server-side helpers — paging params + standard JSON payload.
 */

/**
 * @return array{draw:int,start:int,length:int,search:string}
 */
function crmDtParams($maxLength = 100)
{
    $draw = (int) ($_POST['draw'] ?? 0);
    $start = max(0, (int) ($_POST['start'] ?? 0));
    $length = (int) ($_POST['length'] ?? 10);
    if ($length < 0 || $length > (int) $maxLength) {
        $length = (int) $maxLength;
    }
    if ($length === 0) {
        $length = 10;
    }
    $search = trim((string) ($_POST['q'] ?? ''));
    if ($search === '') {
        $search = trim((string) ($_POST['search']['value'] ?? ''));
    }
    return [
        'draw' => $draw,
        'start' => $start,
        'length' => $length,
        'search' => $search,
    ];
}

/**
 * COUNT(*) helper. $sql must select a single numeric column (alias c preferred).
 */
function crmDtCount(mysqli $conn, $sql)
{
    $res = $conn->query($sql);
    if ($res && ($row = $res->fetch_assoc())) {
        if (isset($row['c'])) {
            return (int) $row['c'];
        }
        return (int) reset($row);
    }
    return 0;
}

function crmDtLimitSql($start, $length)
{
    return ' LIMIT ' . (int) $length . ' OFFSET ' . (int) $start;
}

/**
 * Standard DataTables serverSide JSON (+ optional extra keys like can_select).
 *
 * @param array $extra
 * @return array
 */
function crmDtResponse($draw, $recordsTotal, $recordsFiltered, array $data, array $extra = [])
{
    return array_merge([
        'draw' => (int) $draw,
        'recordsTotal' => (int) $recordsTotal,
        'recordsFiltered' => (int) $recordsFiltered,
        'data' => $data,
    ], $extra);
}

/**
 * Count total (status-only) + filtered, then append LIMIT to a SELECT.
 * $fromWhere e.g. "`expenses` e WHERE e.status = 'active' AND ..."
 * $selectCols e.g. "e.*"
 * $orderSql e.g. "e.id DESC"
 * $statusFromWhere optional narrower FROM/WHERE for recordsTotal (defaults to filtered).
 *
 * @return array{0:int,1:int,2:?mysqli_result}
 */
function crmDtQuery(mysqli $conn, $selectCols, $fromWhere, $orderSql, array $dt, $statusFromWhere = null)
{
    $fromWhere = trim((string) $fromWhere);
    $filtered = crmDtCount($conn, 'SELECT COUNT(*) AS c FROM ' . $fromWhere);
    if ($statusFromWhere !== null && $statusFromWhere !== '') {
        $total = crmDtCount($conn, 'SELECT COUNT(*) AS c FROM ' . $statusFromWhere);
    } else {
        $total = $filtered;
    }
    $sql = 'SELECT ' . $selectCols . ' FROM ' . $fromWhere
        . ' ORDER BY ' . $orderSql
        . crmDtLimitSql($dt['start'], $dt['length']);
    $res = $conn->query($sql);
    return [$total, $filtered, $res];
}
