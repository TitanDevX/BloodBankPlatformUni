import QRCode from "../vendor/qr-encoder/index.js";
import errorCorrection from "../vendor/qr-encoder/QRErrorCorrectLevel.js";

const quietZone = 4;

export function qrDrawing(value) {
  const qr = new QRCode(-1, errorCorrection.M);
  const bytes = new TextEncoder().encode(value);
  qr.addData(Array.from(bytes, (byte) => String.fromCharCode(byte)).join(""));
  qr.make();

  const size = qr.getModuleCount();
  const segments = [];
  for (let row = 0; row < size; row += 1) {
    for (let column = 0; column < size; column += 1) {
      if (qr.isDark(row, column)) {
        segments.push(`M${column + quietZone} ${row + quietZone}h1v1h-1z`);
      }
    }
  }

  return { size: size + quietZone * 2, path: segments.join("") };
}
