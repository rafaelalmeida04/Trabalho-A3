// Gera packaging/minos.ico e packaging/minos.png a partir do desenho do logo (sem dependências).
// Uso: node packaging/gerar-icone.js
'use strict';
const fs = require('fs');
const path = require('path');
const zlib = require('zlib');

// Mesmo desenho de assets/img/logo.svg (grade 64x64)
const caminhos = [
  [[32, 12], [12, 12], [12, 52], [52, 52], [52, 12], [40, 12]],
  [[40, 20], [44, 20], [44, 44], [20, 44], [20, 20], [32, 20]],
  [[32, 28], [36, 28], [36, 36], [28, 36], [28, 28]],
];
const TRACO = 3.6 / 2;
const RAIO = 16;

function distSeg(px, py, [ax, ay], [bx, by]) {
  const dx = bx - ax, dy = by - ay;
  const t = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / (dx * dx + dy * dy)));
  return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

function dentroRet(x, y) { // retângulo arredondado 0..64
  const cx = Math.min(Math.max(x, RAIO), 64 - RAIO);
  const cy = Math.min(Math.max(y, RAIO), 64 - RAIO);
  return RAIO - Math.hypot(x - cx, y - cy); // >0 dentro
}

function renderizar(tam) {
  const px = Buffer.alloc(tam * tam * 4);
  const esc = 64 / tam;
  const AA = 4;
  for (let y = 0; y < tam; y++) {
    for (let x = 0; x < tam; x++) {
      let r = 0, g = 0, b = 0, a = 0;
      for (let sy = 0; sy < AA; sy++) for (let sx = 0; sx < AA; sx++) {
        const u = (x + (sx + 0.5) / AA) * esc, v = (y + (sy + 0.5) / AA) * esc;
        if (dentroRet(u, v) <= 0) continue;
        let d = Infinity;
        for (const c of caminhos) for (let i = 0; i < c.length - 1; i++) d = Math.min(d, distSeg(u, v, c[i], c[i + 1]));
        let cr, cg, cb;
        if (d <= TRACO) { cr = cg = cb = 255; }
        else { // degradê #a78bfa -> #6d28d9 na diagonal
          const t = (u + v) / 128;
          cr = 167 + (109 - 167) * t; cg = 139 + (40 - 139) * t; cb = 250 + (217 - 250) * t;
        }
        r += cr; g += cg; b += cb; a += 255;
      }
      const n = AA * AA, o = (y * tam + x) * 4;
      const cobertura = a / 255;
      px[o] = cobertura ? r / cobertura : 0; px[o + 1] = cobertura ? g / cobertura : 0;
      px[o + 2] = cobertura ? b / cobertura : 0; px[o + 3] = a / n;
    }
  }
  return px;
}

function crc32(buf) {
  let c, crc = 0xffffffff;
  for (let n = 0; n < buf.length; n++) {
    c = (crc ^ buf[n]) & 0xff;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    crc = (crc >>> 8) ^ c;
  }
  return (crc ^ 0xffffffff) >>> 0;
}

function png(tam) {
  const px = renderizar(tam);
  const linhas = Buffer.alloc((tam * 4 + 1) * tam);
  for (let y = 0; y < tam; y++) {
    linhas[y * (tam * 4 + 1)] = 0;
    px.copy(linhas, y * (tam * 4 + 1) + 1, y * tam * 4, (y + 1) * tam * 4);
  }
  const bloco = (tipo, dados) => {
    const len = Buffer.alloc(4); len.writeUInt32BE(dados.length);
    const td = Buffer.concat([Buffer.from(tipo), dados]);
    const crc = Buffer.alloc(4); crc.writeUInt32BE(crc32(td));
    return Buffer.concat([len, td, crc]);
  };
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(tam, 0); ihdr.writeUInt32BE(tam, 4);
  ihdr[8] = 8; ihdr[9] = 6; ihdr[10] = 0; ihdr[11] = 0; ihdr[12] = 0;
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    bloco('IHDR', ihdr), bloco('IDAT', zlib.deflateSync(linhas, { level: 9 })), bloco('IEND', Buffer.alloc(0)),
  ]);
}

const tamanhos = [16, 24, 32, 48, 64, 128, 256];
const imagens = tamanhos.map(png);
const cab = Buffer.alloc(6 + 16 * tamanhos.length);
cab.writeUInt16LE(0, 0); cab.writeUInt16LE(1, 2); cab.writeUInt16LE(tamanhos.length, 4);
let deslocamento = cab.length;
tamanhos.forEach((t, i) => {
  const o = 6 + i * 16;
  cab[o] = t >= 256 ? 0 : t; cab[o + 1] = t >= 256 ? 0 : t; cab[o + 2] = 0; cab[o + 3] = 0;
  cab.writeUInt16LE(1, o + 4); cab.writeUInt16LE(32, o + 6);
  cab.writeUInt32LE(imagens[i].length, o + 8); cab.writeUInt32LE(deslocamento, o + 12);
  deslocamento += imagens[i].length;
});
fs.writeFileSync(path.join(__dirname, 'minos.ico'), Buffer.concat([cab, ...imagens]));
fs.writeFileSync(path.join(__dirname, 'minos.png'), imagens[imagens.length - 1]);
console.log('minos.ico e minos.png gerados');
