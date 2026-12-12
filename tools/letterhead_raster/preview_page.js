/**
 * Full-page PDF → PNG preview.
 * Usage: node preview_page.js <input.pdf> <output.png> [scale=2]
 */
const fs = require('fs');
const { createCanvas, DOMMatrix, Path2D } = require('@napi-rs/canvas');
if (typeof global.DOMMatrix === 'undefined') global.DOMMatrix = DOMMatrix;
if (typeof global.Path2D === 'undefined') global.Path2D = Path2D;
const pdfjs = require('pdfjs-dist/legacy/build/pdf.js');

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
  }
}

async function main() {
  const inPdf = process.argv[2];
  const outPng = process.argv[3];
  const scale = parseFloat(process.argv[4] || '2');
  if (!inPdf || !outPng) {
    console.error('Usage: node preview_page.js <in.pdf> <out.png> [scale]');
    process.exit(1);
  }
  const data = new Uint8Array(fs.readFileSync(inPdf));
  const canvasFactory = new NapiCanvasFactory();
  const doc = await pdfjs.getDocument({
    data,
    disableWorker: true,
    canvasFactory,
    // Prefer system font substitution so preview is readable (embedded subsets often tofu)
    disableFontFace: true,
    useSystemFonts: true,
    verbosity: 0,
  }).promise;
  const page = await doc.getPage(1);
  const viewport = page.getViewport({ scale });
  const canvas = createCanvas(viewport.width, viewport.height);
  const ctx = canvas.getContext('2d');
  await page.render({ canvasContext: ctx, viewport, canvasFactory }).promise;
  fs.writeFileSync(outPng, canvas.toBuffer('image/png'));
  console.log('wrote', outPng, Math.round(viewport.width) + 'x' + Math.round(viewport.height));
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
