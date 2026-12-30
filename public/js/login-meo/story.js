// Kịch bản một vòng: chạy vào, nhảy bám thẻ, đạp ra, cuộn tròn, bung thành icon mặt.
// Mọi thứ là hàm của t nên cùng t luôn cho cùng một khung hình.
import { drawFace } from './face.js';
import { POSES, FOOT, blend, drawCat, gallop } from './cat.js';
import { groundAt } from './sky.js';

export const CYCLE = 18;
export const RATE = 1.6; // nhịp phi mỗi giây, đo từ tham chiếu
export const KEYS = { crouch: 1.95, leap: 2.15, cling: 2.7, kick: 3.2, land: 3.95, face: 4.05, ready: 5.2, leave: 15.6 };

const TAU = Math.PI * 2;
const clamp = x => Math.max(0, Math.min(1, x));
const ease = x => { x = clamp(x); return x * x * (3 - 2 * x); };
const mix = (a, b, k) => a + (b - a) * k;
const hangEnd = { ...POSES.cling, head: 1.3, turn: -1 }; // ngoái nhìn ra ngoài trước khi đạp
const spring = (x, freq, damp) => x <= 0 ? 0 : 1 - Math.exp(-damp * x) * Math.cos(freq * x);

export function blinkAt(t) {
  let b = 0;
  for (const at of [6.4, 9.1, 9.42, 12.7, 14.6]) b = Math.max(b, 1 - Math.abs(t - at) / .11);
  return clamp(b * 1.4);
}

// stage: { wall: cột mép thẻ, ground: hàng mặt đất, size: hệ số cỡ }. Trả về tâm và cỡ để đặt quầng sáng.
export function drawStory(R, time, stage, { look = [0, 0], follow = 0, happy = 0, bounce = 0, shy = 0, peek = 0, calm = 0, hat = null } = {}) {
  const t = ((time % CYCLE) + CYCLE) % CYCLE, K = KEYS, { wall, ground, size: z } = stage;
  const floor = x => groundAt(x, ground), home = wall * .5, runEnd = wall - 40 * z;
  const side = (x, y, rot, pose, flip = 1, sx = 1, sy = 1) => {
    const p = { ...pose, happy, shy, hat };
    R.place(x, y - (p.lift - bounce * 9) * z, rot + p.pitch * flip, z * sx * (1 + bounce) * flip, z * sy * (1 - bounce));
    drawCat(R, p); R.identity();
    return { x, y, r: 26 * z, kind: 'cat' };
  };

  if (t < K.leap) {
    const x = mix(-30 * z, runEnd, t / K.crouch), k = ease((t - K.crouch) / .16);
    const p = blend(gallop(t * RATE * TAU, 1 - .38 * calm), POSES.crouch, k);
    return side(Math.min(x, runEnd + 2 * z * k), floor(Math.min(x, runEnd)) - FOOT * z, 0, p);
  }
  const gripX = wall - 13.5 * z, gripY = ground - 37 * z;
  if (t < K.cling) {
    const u = (t - K.leap) / (K.cling - K.leap), k = ease((u - .5) / .5);
    const x = mix(runEnd + 2 * z, gripX, u), y0 = floor(runEnd) - FOOT * z;
    const y = mix(y0, gripY, u) - 7 * z * 4 * u * (1 - u);
    const p = blend(blend(POSES.crouch, POSES.leap, ease(u / .3)), POSES.cling, k);
    return side(x, y, mix(-.5 * ease(u / .25), -1.42, k), p);
  }
  if (t < K.kick) {
    const u = (t - K.cling) / (K.kick - K.cling), hit = Math.exp(-u * 7);
    const coil = ease((u - .7) / .3); // nén người trước khi đạp
    const p = { ...hangEnd, head: mix(POSES.cling.head, hangEnd.head, ease((u - .15) / .3)), turn: mix(1, -1, ease((u - .15) / .3)), blink: clamp(1 - Math.abs(u - .62) / .1) };
    return side(gripX + (2 * hit + 2.5 * coil) * z, gripY + 5 * u * z, -1.42, p, 1, 1 - .1 * hit - .12 * coil, 1 - .1 * hit);
  }
  const ballR = 11 * z;
  if (t < K.land) {
    const u = (t - K.kick) / (K.land - K.kick), y1 = floor(home) - ballR;
    const x = mix(gripX + 2.5 * z, home, u), y = mix(gripY + 5 * z, y1, u * u) - 15 * z * 4 * u * (1 - u) * (1 - u * .4);
    const p = blend(hangEnd, POSES.ball, ease(u / .32)), rest = ease(u / .12);
    return side(x, y, -1.42 - (TAU * 1.5 - 1.42) * u, p, 1, mix(.88, 1, rest), 1);
  }

  const S = 27 * z;
  if (t < K.leave) {
    const a = t - K.land, b = t - K.face;
    const squash = a < .1 ? a / .1 * .34 : .34 * Math.exp(-(a - .1) * 7) * Math.cos((a - .1) * 15);
    const big = mix(ballR / .82, S, Math.max(0, spring(b, 9, 6)));
    const breathe = b > 1.2 ? Math.sin((t - K.ready) * 1.7) * .012 : 0;
    const face = {
      grow: spring(a - .02, 8, 7), ears: spring(b - .2, 13, 7), blink: blinkAt(t),
      lookX: ease((t - 7) / .4) * -.8 + ease((t - 8.6) / .5) * 1.6 + ease((t - 11.4) / .5) * -.8,
      lookY: ease((t - 7) / .4) * -.3 + ease((t - 11.4) / .5) * .3, happy, shy, peek, hat,
    };
    face.lookX = mix(face.lookX, look[0], follow); face.lookY = mix(face.lookY, look[1], follow);
    const sy = big * (1 - bounce) * (1 - squash + breathe), sx = big * (1 + bounce) * (1 + squash * .7 - breathe);
    const bottom = floor(home) + 1;
    R.place(home, bottom - .82 * sy, 0, sx, sy); drawFace(R, face); R.identity();
    return { x: home, y: bottom - .82 * sy, r: 34 * z, kind: 'face' };
  }
  // Thu mặt về quả cầu rồi lăn ra mép trái.
  const u = t - K.leave;
  if (u < .5) {
    const k = ease(u / .5), s = mix(S, ballR / .82, k);
    R.place(home, floor(home) + 1 - .82 * s, 0, s, s); drawFace(R, { grow: 1 - k, ears: 1 - ease(u / .3) }); R.identity();
    return { x: home, y: floor(home) - s, r: 30 * z, kind: 'face' };
  }
  const v = (u - .5) / (CYCLE - K.leave - .5), x = mix(home, -20 * z, v * v);
  return side(x, floor(x) - ballR, -(home - x) / ballR, POSES.ball);
}
