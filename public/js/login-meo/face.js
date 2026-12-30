// Mặt mèo nhìn thẳng, dạng icon: khối trắng, nét mặt là khoảng hở. Đơn vị: nửa bề ngang mặt = 1.
import { INK, TONE as T } from './looks.js';
import { PART } from './cat.js';

const HALF = [[0, -.55], [.32, -.57], [.62, -.50], [.86, -.26], [.99, .08], [1.0, .36], [.84, .62], [.48, .78], [0, .82]];
const OUTLINE = [...HALF, ...HALF.slice(1, -1).reverse().map(([x, y]) => [-x, y])];

// grow: 0 là quả cầu trơn, 1 là mặt đủ nét. ears: tai mọc trễ hơn. look: hướng nhìn -1..1. happy: mắt cười.
export function drawFace(R, { grow = 1, ears = 1, blink = 0, lookX = 0, lookY = 0, happy = 0, shy = 0, peek = 0, hat = null }) {
  const e = Math.max(0, ears), g = Math.max(0, Math.min(1, grow));
  const f = g > .02 ? .5 + .5 * g : 0;     // nét mặt bung nhanh hơn khối đầu
  const back = -.04, front = .10;           // lớp trước dịch nhiều, lớp sau dịch ngược
  for (const d of [-1, 1]) {
    const x = d * .56 + lookX * back, tipX = d * (.60 + .14 * e) + lookX * back * 2, tipY = -.3 - .53 * e;
    R.limb(x, -.22, .39, tipX, tipY, .12, T.LIGHT, PART.HEAD);
    if (e > .3) R.limb(x + d * .04, -.47, .13, tipX - d * .01, tipY + .15, .045, T.DARK, PART.HEAD);
  }
  R.blob(OUTLINE.map(([x, y]) => {
    const a = Math.atan2(y, x);
    return [Math.cos(a) * .82 * (1 - g) + x * g, Math.sin(a) * .82 * (1 - g) + y * g];
  }), T.LIGHT, PART.HEAD);
  if (!f) return;

  if (hat && e > .3) {
    const s = Math.min(1, e), hx = lookX * .02, top = -.53;
    hat({
      limb: (a, b, r0, c, d, r1, col) => R.limb(a * s + hx, b * s + top, r0 * s, c * s + hx, d * s + top, r1 * s, INK(col), PART.HEAD),
      oval: (x, y, a, b, col) => R.ellipse(x * s + hx, y * s + top, a * s, b * s, 0, INK(col), PART.HEAD),
      poly: (pts, col) => R.blob(pts.map(([x, y]) => [x * s + hx, y * s + top]), INK(col), PART.HEAD, true),
    });
  }

  const ox = lookX * front, oy = lookY * front;
  const line = (a, b, c, d, r) => R.limb(a * f + ox, b * f + oy, r, c * f + ox, d * f + oy, r, T.DARK, PART.FACE);
  const joy = shy > .5 ? 0 : happy;
  for (const d of [-1, 1]) {
    // Đang gõ mật khẩu thì nhắm mắt; bật hiện mật khẩu thì hé một mắt.
    const shut = Math.max(blink, joy < .5 ? joy * 2 : 0, shy * (d > 0 ? 1 - .55 * peek : 1));
    const x = d * .45 * f + ox * 1.3, y = .14 * f + oy * 1.3;
    if (joy >= .5 || shut > .7) {
      const bow = joy >= .5 ? -.11 : .07, base = y + (joy >= .5 ? .06 : .02);
      R.limb(x - .15, base, .032, x, base + bow, .036, T.DARK, PART.FACE);
      R.limb(x, base + bow, .036, x + .15, base, .032, T.DARK, PART.FACE);
    } else {
      R.ellipse(x, y, .145 * f, .19 * f * (1 - shut), 0, T.DARK, PART.FACE);
      if (shut < .3) {
        R.ellipse(x + .05, y - .075, .055 * f, .06 * f, 0, T.LIGHT, PART.FACE);
        R.ellipse(x - .055, y + .085, .028 * f, .028 * f, 0, T.LIGHT, PART.FACE);
      }
    }
    if (g > .8) {
      line(d * .74, .36, d * .94, .32, .02); line(d * .74, .47, d * .93, .50, .02);
      line(0, .46, d * .08, .52, .022); line(d * .08, .52, d * .17, .47, .022);
    }
  }
  R.ellipse(ox, .37 * f + oy, .07 * f, .048 * f, 0, T.DARK, PART.FACE);
}
