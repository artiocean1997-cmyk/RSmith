<?php
/**
 * Internal: render first page of a letterhead PDF to canvas (for Chrome screenshot).
 * Query: src=relative/path.pdf
 */
require_once dirname(__DIR__) . '/config/app.php';

$src = isset($_GET['src']) ? str_replace('\\', '/', (string) $_GET['src']) : '';
$src = ltrim($src, '/');
if ($src === '' || strpos($src, '..') !== false || !preg_match('/\.pdf$/i', $src)) {
    http_response_code(400);
    echo 'Invalid src';
    exit;
}
$abs = dirname(__DIR__) . '/' . $src;
if (!is_file($abs)) {
    http_response_code(404);
    echo 'Not found';
    exit;
}
$pdfUrl = app_url($src);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>LH_BANNER_PENDING</title>
<style>
  html, body { margin: 0; padding: 0; background: #fff; }
  #c { display: block; }
</style>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
</head>
<body>
<canvas id="c"></canvas>
<script>
(async function () {
  try {
    if (!window.pdfjsLib) throw new Error('pdfjs missing');
    pdfjsLib.GlobalWorkerOptions.workerSrc =
      'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    var pdf = await pdfjsLib.getDocument(<?php echo json_encode($pdfUrl); ?>).promise;
    var page = await pdf.getPage(1);
    var viewport = page.getViewport({ scale: 2 });
    var canvas = document.getElementById('c');
    canvas.width = viewport.width;
    canvas.height = viewport.height;
    await page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise;
    document.title = 'LH_BANNER_READY';
    document.body.setAttribute('data-ready', '1');
  } catch (e) {
    document.title = 'LH_BANNER_ERROR';
    document.body.setAttribute('data-ready', '0');
    document.body.setAttribute('data-err', String(e && e.message ? e.message : e));
  }
})();
</script>
</body>
</html>
