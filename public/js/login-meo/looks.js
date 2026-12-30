// Bảng màu và thang ký hiệu dùng chung cho cảnh động.
export const G = { NONE: 0, DOT: 1, RING_S: 2, RING: 3, RING_CORE: 4, SQ: 5, SQ_CORE: 6, FULL: 7, X: 8, PLUS: 9, BIG: 10, SOLID: 11 };

// Chỉ số màu trong texture lưới -> màu thật.
export const C = { LIGHT: 0, MID: 1, BROWN: 2, CLOUD: 3, HILL: 4, GROUND: 5, ACCENT: 6, MOON: 7, RED: 8, GOLD: 9, GREEN: 10, PINK: 11, ORANGE: 12, NAVY: 13, PURPLE: 14, TEAL: 15 };
export const PALETTE = ['#FFFFFF', '#BDD0FB', '#8A4F2D', '#92B1F5', '#6C96F2', '#5F8DF0', '#FFF3C4', '#FFF3C4',
  '#F0384A', '#FFD23F', '#35D69A', '#FFA3C7', '#FF8A1F', '#101D52', '#B79BFF', '#0E8F6E'];

// Nền phẳng một màu như trang tham chiếu; vẫn giữ 4 nấc để đổi thành dải khi cần.
export const SKY = ['#2563EB', '#2563EB', '#2563EB', '#2563EB'];

export const TONE = { NONE: 0, LIGHT: 1, MID: 2, DARK: 3 };
// Tông từ 10 trở lên là tô thẳng bằng một màu trong bảng (đạo cụ ngày lễ).
export const INK = color => 10 + color;
export const RAMP = [G.NONE, G.DOT, G.DOT, G.RING_S, G.RING, G.RING_CORE, G.SQ, G.SQ_CORE];

export function rgb(hex) {
  const n = parseInt(hex.slice(1), 16);
  return [(n >> 16) / 255, ((n >> 8) & 255) / 255, (n & 255) / 255];
}

// Số giả ngẫu nhiên 0..1 tính từ toạ độ nguyên, không dùng Math.random.
export function hash(x, y, z = 0) {
  let h = Math.imul(x | 0, 374761393) ^ Math.imul(y | 0, 668265263) ^ Math.imul(z | 0, 2147483647);
  h = Math.imul(h ^ (h >>> 13), 1274126177);
  return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
}
