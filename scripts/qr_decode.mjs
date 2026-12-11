// Decodes the QR codes on a ticket page with jsQR, the same decoder the door
// page falls back to. The SVG path is rasterised here by an even-odd fill test
// at the centre of each module, so no browser is needed.
//   node scripts/qr_decode.mjs < order-page.html
// Prints one decoded payload per line; exits 1 if any code fails to decode.
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const jsQR = createRequire(import.meta.url)(path.join(here, '../public/vendor/jsqr/jsQR.js'));

const html = readFileSync(0, 'utf8');
const paths = [...html.matchAll(/<path[^>]* d="([^"]+)"/g)].map((m) => m[1]);
if (paths.length === 0) {
  console.error('no QR codes found');
  process.exit(1);
}

function polygons(d) {
  const polys = [];
  let cur = null;
  for (const [, cmd, x, y] of d.matchAll(/([MLZ])\s*(?:(-?[\d.]+)[ ,](-?[\d.]+))?/g)) {
    if (cmd === 'M') { cur = [[+x, +y]]; polys.push(cur); }
    else if (cmd === 'L') cur.push([+x, +y]);
  }
  return polys;
}

function inside(polys, px, py) {
  let odd = false;
  for (const poly of polys) {
    for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
      const [xi, yi] = poly[i];
      const [xj, yj] = poly[j];
      if ((yi > py) !== (yj > py) && px < ((xj - xi) * (py - yi)) / (yj - yi) + xi) odd = !odd;
    }
  }
  return odd;
}

let failed = 0;
for (const d of paths) {
  const polys = polygons(d);
  const n = Math.max(...polys.flat().flat()); // modules per side
  const quiet = 4, scale = 6, side = (n + 2 * quiet) * scale;
  const data = new Uint8ClampedArray(side * side * 4).fill(255);
  for (let my = 0; my < n; my++) {
    for (let mx = 0; mx < n; mx++) {
      if (!inside(polys, mx + 0.5, my + 0.5)) continue;
      for (let y = 0; y < scale; y++) {
        for (let x = 0; x < scale; x++) {
          const i = (((my + quiet) * scale + y) * side + (mx + quiet) * scale + x) * 4;
          data[i] = data[i + 1] = data[i + 2] = 0;
        }
      }
    }
  }
  const code = jsQR(data, side, side);
  if (code) console.log(code.data);
  else { console.log('UNREADABLE'); failed++; }
}
process.exit(failed ? 1 : 0);
