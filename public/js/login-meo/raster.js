// Tô hình vào lưới ô: mọi hình được thử tại tâm ô, trong hệ toạ độ riêng của chủ thể.
export const SS = 2; // mỗi ô chia 2 x 2 điểm mẫu để mép hình mượt

export class Raster {
  constructor(gridCols, gridRows) {
    const cols = gridCols * SS, rows = gridRows * SS;
    this.cols = cols; this.rows = rows; this.gridCols = gridCols; this.gridRows = gridRows;
    this.tone = new Uint8Array(cols * rows);
    this.part = new Uint8Array(cols * rows);
    this.identity();
  }
  clear() { this.tone.fill(0); this.part.fill(0); }
  identity() { this.m = [1, 0, 0, 1, 0, 0]; this.inv = [1, 0, 0, 1, 0, 0]; }

  // Dịch tới (x,y), xoay rot, rồi co giãn (sx,sy); sx âm là lật ngang.
  place(x, y, rot, sx, sy) {
    const c = Math.cos(rot), s = Math.sin(rot);
    const a = c * sx, b = s * sx, d = -s * sy, e = c * sy, det = a * e - b * d;
    this.m = [a * SS, b * SS, d * SS, e * SS, x * SS, y * SS];
    this.inv = [e / det / SS, -b / det / SS, -d / det / SS, a / det / SS];
  }
  point(x, y) { const m = this.m; return [m[0] * x + m[2] * y + m[4], m[1] * x + m[3] * y + m[5]]; }

  fill(x0, y0, x1, y1, tone, part, inside) {
    const pts = [this.point(x0, y0), this.point(x1, y0), this.point(x0, y1), this.point(x1, y1)];
    const xs = pts.map(p => p[0]), ys = pts.map(p => p[1]);
    const cx0 = Math.max(0, Math.floor(Math.min(...xs))), cx1 = Math.min(this.cols - 1, Math.ceil(Math.max(...xs)));
    const cy0 = Math.max(0, Math.floor(Math.min(...ys))), cy1 = Math.min(this.rows - 1, Math.ceil(Math.max(...ys)));
    const [a, b, d, e] = this.inv, tx = this.m[4], ty = this.m[5];
    for (let r = cy0; r <= cy1; r++) for (let c = cx0; c <= cx1; c++) {
      const X = c + .5 - tx, Y = r + .5 - ty;
      if (inside(a * X + d * Y, b * X + e * Y)) { const i = r * this.cols + c; this.tone[i] = tone; this.part[i] = part; }
    }
  }

  // Hình bầu dục có tâm khoá vào điểm mẫu, để mắt không nhấp nháy khi chủ thể di chuyển.
  stamp(x, y, rx, ry, tone, part) {
    const p = this.point(x, y), c = Math.floor(p[0]), w = Math.floor(p[1]), k = Math.hypot(this.m[0], this.m[1]);
    const a = Math.max(.6, rx * k), b = Math.max(.6, ry * k);
    for (let j = -Math.ceil(b); j <= b; j++) for (let i = -Math.ceil(a); i <= a; i++) {
      const X = c + i, Y = w + j;
      if ((i * i) / (a * a) + (j * j) / (b * b) > 1 || X < 0 || Y < 0 || X >= this.cols || Y >= this.rows) continue;
      this.tone[Y * this.cols + X] = tone; this.part[Y * this.cols + X] = part;
    }
  }

  ellipse(cx, cy, rx, ry, rot, tone, part) {
    if (rx <= 0 || ry <= 0) return;
    const c = Math.cos(rot), s = Math.sin(rot), R = Math.max(rx, ry);
    this.fill(cx - R, cy - R, cx + R, cy + R, tone, part, (x, y) => {
      const u = ((x - cx) * c + (y - cy) * s) / rx, v = ((y - cy) * c - (x - cx) * s) / ry;
      return u * u + v * v <= 1;
    });
  }

  // Khúc thuôn: bán kính đổi đều từ r0 tới r1.
  limb(x0, y0, r0, x1, y1, r1, tone, part) {
    const dx = x1 - x0, dy = y1 - y0, L = dx * dx + dy * dy || 1e-6, R = Math.max(r0, r1);
    this.fill(Math.min(x0, x1) - R, Math.min(y0, y1) - R, Math.max(x0, x1) + R, Math.max(y0, y1) + R, tone, part, (x, y) => {
      const k = Math.max(0, Math.min(1, ((x - x0) * dx + (y - y0) * dy) / L)), r = r0 + (r1 - r0) * k;
      const ex = x - x0 - dx * k, ey = y - y0 - dy * k;
      return ex * ex + ey * ey <= r * r;
    });
  }

  // Đường cong khép kín qua các điểm (Catmull-Rom), tô bằng quét hàng tại tâm ô.
  // sharp = true thì nối thẳng các điểm.
  blob(points, tone, part, sharp = false) {
    const n = points.length, P = [];
    for (let i = 0; i < n; i++) {
      const [a, b, c, d] = [points[(i + n - 1) % n], points[i], points[(i + 1) % n], points[(i + 2) % n]];
      for (let k = 0; k < (sharp ? 1 : 6); k++) {
        const t = k / 6, f = j => .5 * (2 * b[j] + (c[j] - a[j]) * t + (2 * a[j] - 5 * b[j] + 4 * c[j] - d[j]) * t * t + (3 * b[j] - a[j] - 3 * c[j] + d[j]) * t * t * t);
        P.push(this.point(f(0), f(1)));
      }
    }
    const ys = P.map(p => p[1]);
    for (let r = Math.max(0, Math.floor(Math.min(...ys))); r <= Math.min(this.rows - 1, Math.max(...ys)); r++) {
      const y = r + .5, hits = [];
      for (let i = 0; i < P.length; i++) {
        const p = P[i], q = P[(i + 1) % P.length];
        if ((p[1] <= y) !== (q[1] <= y)) hits.push(p[0] + (y - p[1]) / (q[1] - p[1]) * (q[0] - p[0]));
      }
      hits.sort((a, b) => a - b);
      for (let h = 0; h + 1 < hits.length; h += 2)
        for (let c = Math.max(0, Math.ceil(hits[h] - .5)); c + .5 < hits[h + 1] && c < this.cols; c++) {
          const i = r * this.cols + c; this.tone[i] = tone; this.part[i] = part;
        }
    }
  }
}
