// Bầu trời theo giờ và thời tiết: trả về bảng màu, vị trí mặt trời/mặt trăng. Chỉ phụ thuộc giờ và thời tiết.
import { C, PALETTE, hash, rgb } from './looks.js';

// Giờ, nền trời, mây, đồi xa, mặt đất, mặt trời/trăng. Nền luôn đủ tối để chữ trắng đạt 4.5:1.
const KEYS = [
  [0, '#0A1A30', '#34506F', '#1D3854', '#28486A', '#F4F1D8'],
  [4.6, '#0D1E3A', '#3A5278', '#22395F', '#2C4771', '#F4F1D8'],
  [5.3, '#3B2E66', '#8A66A0', '#574688', '#665394', '#FFC9A0'],
  [5.9, '#8F3F60', '#F0A79C', '#B8687F', '#C77B8E', '#FFC27A'],
  [6.6, '#A4523A', '#FFC796', '#CB8362', '#D79678', '#FFDC8A'],
  [7.6, '#14708F', '#8CC3D3', '#4C97AF', '#5EA5BB', '#FFEDB0'],
  [10, '#1766B8', '#9CC8F2', '#5597DC', '#65A2E2', '#FFE58F'],
  [14.5, '#2563EB', '#A3BEF8', '#6C96F2', '#6A95F2', '#FFE58F'],
  [16.3, '#6656A6', '#D3B4D8', '#9583C4', '#A08FCB', '#FFD98A'],
  [17.2, '#AC4A2C', '#FFBE85', '#D07F58', '#DB9068', '#FFD15C'],
  [17.9, '#8A2F52', '#F0918C', '#B45B77', '#C26E84', '#FFAE5C'],
  [18.6, '#3A2A63', '#80609E', '#524284', '#604F91', '#F4E3D0'],
  [19.6, '#0E1E3C', '#3A5278', '#22395F', '#2C4771', '#F4F1D8'],
  [24, '#0A1A30', '#34506F', '#1D3854', '#28486A', '#F4F1D8'],
].map(([h, ...colors]) => [h, ...colors.map(rgb)]);

export const RISE = 5.6, SET = 18.2;
const BASE = PALETTE.map(rgb), GREY = rgb('#34475C'), GREY_NIGHT = rgb('#0C1522'), NAVY_NIGHT = rgb('#48609C'), WHITE = [1, 1, 1], BLACK = [0, 0, 0];
const mix = (a, b, k) => a.map((v, i) => v + (b[i] - v) * k);
const clamp = x => Math.max(0, Math.min(1, x));
const wrap = h => ((h % 24) + 24) % 24;

export function skyAt(hourIn, { cloud = .3, rain = 0 } = {}, flash = 0) {
  const hour = wrap(hourIn);
  let i = 1;
  while (KEYS[i][0] < hour) i++;
  const [a, b] = [KEYS[i - 1], KEYS[i]], k = (hour - a[0]) / (b[0] - a[0]);
  let [sky, clouds, hill, ground, orb] = [1, 2, 3, 4, 5].map(j => mix(a[j], b[j], k));
  const night = clamp(hour < 12 ? (5.6 - hour) / 1 : (hour - 18) / 1);
  // Trời mưa hoặc nhiều mây thì xám lại.
  const dull = clamp(Math.max((cloud - .6) * .7, rain * .3 + (rain > .02 ? .4 : 0))), grey = mix(GREY, GREY_NIGHT, night);
  sky = mix(sky, grey, dull); hill = mix(hill, mix(grey, WHITE, .2), dull); ground = mix(ground, mix(grey, WHITE, .26), dull);
  clouds = mix(mix(clouds, mix(grey, WHITE, .42), dull), WHITE, flash * .75); sky = mix(sky, WHITE, flash * .1);
  const pal = BASE.slice();
  pal[C.CLOUD] = clouds; pal[C.HILL] = hill; pal[C.GROUND] = ground; pal[C.MOON] = orb;
  pal[C.NAVY] = mix(BASE[C.NAVY], NAVY_NIGHT, night);

  const day = hour >= RISE && hour <= SET, span = SET - RISE;
  const u = day ? (hour - RISE) / span : wrap(hour - SET) / (24 - span);
  return {
    pal, sky: [mix(sky, BLACK, .2), mix(sky, BLACK, .1), sky, sky], base: sky, night, day,
    orb: { x: .07 + .86 * u, y: .96 - .8 * Math.sin(Math.PI * u) }, cloud, rain,
  };
}

export function partOfDay(hour) {
  const h = wrap(hour);
  return h < 5 ? 'Đêm khuya' : h < 7 ? 'Bình minh' : h < 11 ? 'Buổi sáng' : h < 13 ? 'Buổi trưa' : h < 16.5 ? 'Buổi chiều' : h < 18.3 ? 'Hoàng hôn' : h < 22 ? 'Buổi tối' : 'Đêm khuya';
}

// Giờ Việt Nam, không phụ thuộc múi giờ của máy đang mở trang.
export function vietnamHour(ms = Date.now()) { return (ms / 36e5 + 7) % 24; }

// Khi không lấy được thời tiết thật: mô phỏng theo mùa mưa/khô của TP.HCM, đổi mỗi giờ.
export function seasonal(ms = Date.now()) {
  const local = new Date(ms + 7 * 36e5), month = local.getUTCMonth() + 1, hour = local.getUTCHours();
  const wet = month >= 5 && month <= 11, dice = hash(Math.floor(ms / 36e5), 77);
  const shower = wet ? (hour >= 13 && hour <= 19 ? .45 : .15) : .03;
  if (dice < shower * .4) return { kind: 'storm', cloud: 1, rain: .9 };
  if (dice < shower) return { kind: 'rain', cloud: .95, rain: .55 };
  return dice < .6 ? { kind: 'clear', cloud: .2, rain: 0 } : { kind: 'cloudy', cloud: .75, rain: 0 };
}
