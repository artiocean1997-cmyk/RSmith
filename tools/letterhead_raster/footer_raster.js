/**
 * Crop bottom footer band from letterhead PDF → PNG.
 * Usage: node footer_raster.js <input.pdf> <output.png> [ratio=0.20]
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

function rowHasInk(ctx, y, width) {
  const row = ctx.getImageData(0, y, width, 1).data;
  const stepX = Math.max(1, Math.floor(width / 400));
  for (let x = 0; x < width; x += stepX) {
    const i = x * 4;
    if (!isNearWhite(row[i], row[i + 1], row[i + 2], row[i + 3])) return true;
  }
  return false;
}

async function main() {
  const pdfPath = process.argv[2];
  const outPath = process.argv[3];
  const ratio = Math.min(0.35, Math.max(0.12, parseFloat(process.argv[4] || '0.20') || 0.20));

  if (!pdfPath || !outPath) {
    console.error('Usage: node footer_raster.js <in.pdf> <out.png> [ratio]');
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
  await page.render({ canvasContext: full.context, viewport, canvasFactory }).promise;

  const w = viewport.width;
  const h = viewport.height;
  const scanFrom = Math.round(h * (1 - Math.min(0.4, ratio + 0.12)));

  // Find first ink from bottom within footer zone, then pad upward to include orange rule
  let firstInk = h - 1;
  for (let y = h - 1; y >= scanFrom; y--) {
    if (rowHasInk(full.context, y, w)) firstInk = y;
  }
  // Walk upward through white until we hit sustained content edge, include orange line
  let top = Math.max(0, firstInk - Math.round(h * 0.02));
  let whiteRun = 0;
  for (let y = firstInk; y >= scanFrom; y--) {
    if (!rowHasInk(full.context, y, w)) {
      whiteRun++;
      if (whiteRun > Math.round(h * 0.015)) {
        top = y + 1;
        break;
      }
    } else {
      whiteRun = 0;
      top = y;
    }
  }
  // Include a little space above the orange rule
  top = Math.max(0, top - Math.round(h * 0.01));
  const minH = Math.round(h * 0.12);
  if (h - top < minH) top = h - minH;

  const cropH = h - top;
  // Match document content side margins (12mm on A4 210mm) so footer aligns with body
  const sideRatio = 12 / 210;
  const cropX = Math.round(w * sideRatio);
  const cropW = Math.max(1, w - cropX * 2);

  const out = canvasFactory.create(cropW, cropH);
  out.context.fillStyle = '#ffffff';
  out.context.fillRect(0, 0, cropW, cropH);
  out.context.drawImage(
    full.canvas,
    cropX, top, cropW, cropH,
    0, 0, cropW, cropH
  );

  fs.mkdirSync(path.dirname(outPath), { recursive: true });
  fs.writeFileSync(outPath, out.canvas.toBuffer('image/png'));
  console.log('ok ' + outPath + ' ' + cropW + 'x' + cropH + ' top=' + top + ' sideCrop=' + cropX);
}

main().catch((err) => {
  console.error(String(err && err.stack ? err.stack : err));
  process.exit(1);
});
