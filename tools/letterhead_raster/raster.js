/**
 * Rasterize first page of a PDF to a tightly-cropped header PNG.
 * Usage: node raster.js <input.pdf> <output.png> [maxScanRatio=0.45]
 */
const fs = require('fs');
const path = require('path');
const { createCanvas, DOMMatrix, Path2D } = require('@napi-rs/canvas');
if (typeof global.DOMMatrix === 'undefined') global.DOMMatrix = DOMMatrix;
if (typeof global.Path2D === 'undefined') global.Path2D = Path2D;
const pdfjsLib = require('pdfjs-dist/legacy/build/pdf.js');

class NapiCanvasFactory {
  create(width, height) {
    const canvas = createCanvas(width, height);
    return { canvas, context: canvas.getContext('2d') };
  }
  reset(canvasAndContext, width, height) {
    canvasAndContext.canvas.width = width;
    canvasAndContext.canvas.height = height;
  }
  destroy(canvasAndContext) {
    canvasAndContext.canvas.width = 0;
    canvasAndContext.canvas.height = 0;
    canvasAndContext.canvas = null;
    canvasAndContext.context = null;
  }
}

function isNearWhite(r, g, b, a) {
  if (a < 8) return true;
  return r >= 248 && g >= 248 && b >= 248;
}

/** Find last non-white row within [0, maxY) */
function findContentBottom(ctx, width, maxY) {
  const h = Math.min(maxY, ctx.canvas.height);
  const stepX = Math.max(1, Math.floor(width / 400));
  let last = 0;
  for (let y = 0; y < h; y++) {
    const row = ctx.getImageData(0, y, width, 1).data;
    let ink = false;
    for (let x = 0; x < width; x += stepX) {
      const i = x * 4;
      if (!isNearWhite(row[i], row[i + 1], row[i + 2], row[i + 3])) {
        ink = true;
        break;
      }
    }
    if (ink) last = y;
  }
  return last;
}

async function main() {
  const pdfPath = process.argv[2];
  const outPath = process.argv[3];
  const maxScanRatio = Math.min(0.7, Math.max(0.18, parseFloat(process.argv[4] || '0.45') || 0.45));

  if (!pdfPath || !outPath) {
    console.error('Usage: node raster.js <in.pdf> <out.png> [maxScanRatio]');
    process.exit(2);
  }
  if (!fs.existsSync(pdfPath)) {
    console.error('PDF not found: ' + pdfPath);
    process.exit(1);
  }

  const data = new Uint8Array(fs.readFileSync(pdfPath));
  const canvasFactory = new NapiCanvasFactory();
  const doc = await pdfjsLib.getDocument({
    data,
    disableWorker: true,
    canvasFactory,
    verbosity: 0,
  }).promise;
  const page = await doc.getPage(1);
  const viewport = page.getViewport({ scale: 2 });
  const full = canvasFactory.create(viewport.width, viewport.height);
  full.context.fillStyle = '#ffffff';
  full.context.fillRect(0, 0, viewport.width, viewport.height);

  await page.render({
    canvasContext: full.context,
    viewport,
    canvasFactory,
  }).promise;

  const scanMax = Math.round(viewport.height * maxScanRatio);
  let bottom = findContentBottom(full.context, viewport.width, scanMax);
  // Keep padding under orange+black rules so border is not cut at crop edge
  bottom = Math.min(viewport.height - 1, bottom + 22);
  // Minimum useful header height (~18% page) if detection failed
  const minH = Math.round(viewport.height * 0.16);
  let cropH = Math.max(minH, bottom + 1);
  cropH = Math.min(cropH, scanMax);

  // Match document content side margins (12mm on A4 210mm) so header aligns with body
  const sideRatio = 12 / 210;
  const cropX = Math.round(viewport.width * sideRatio);
  const cropW = Math.max(1, viewport.width - cropX * 2);

  const out = canvasFactory.create(cropW, cropH);
  out.context.fillStyle = '#ffffff';
  out.context.fillRect(0, 0, cropW, cropH);
  out.context.drawImage(
    full.canvas,
    cropX, 0, cropW, cropH,
    0, 0, cropW, cropH
  );

  fs.mkdirSync(path.dirname(outPath), { recursive: true });
  fs.writeFileSync(outPath, out.canvas.toBuffer('image/png'));
  console.log('ok ' + outPath + ' ' + cropW + 'x' + cropH + ' sideCrop=' + cropX);
}

main().catch((err) => {
  console.error(String(err && err.stack ? err.stack : err));
  process.exit(1);
});
