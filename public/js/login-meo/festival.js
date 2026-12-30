// Mỗi ngày lễ gồm: hat (mũ của mèo), props (đạo cụ sau lưng mèo), air (hạt bay trên trời).
// Khoá là slug theme trong bảng themes; slug lạ thì dùng cảnh thường.
// Mũ vẽ theo đơn vị nửa bề ngang đầu, gốc ở đỉnh đầu, y âm là lên trên.
import { C, G } from './looks.js';
import { apricotTree, bitexco, city, landmark81 } from './landmarks.js';
import { balloon, bat, blossom, cake, dove, falling, fireworks, flag, flower, gear, lantern, pine, pumpkin, star } from './props.js';

const partyHat = (main, stripe) => h => {
  h.poly([[-.36, .06], [0, -.8], [.36, .06]], main);
  h.limb(-.22, -.22, .035, .16, -.36, .035, stripe); h.limb(-.3, -.04, .035, .28, -.14, .035, stripe);
  h.oval(0, -.82, .12, .12, stripe);
};
const headband = h => { h.limb(-.6, .13, .085, .6, .13, .085, C.RED); star(h, 0, .13, .17, C.GOLD); };

export const FESTIVALS = {
  'tet-duong-lich': {
    hat: partyHat(C.GOLD, C.RED),
    props: s => { city(s); landmark81(s, .115, 1.08); bitexco(s, .875, 1.12); },
    air: s => fireworks(s, 5),
  },

  'tet-nguyen-dan': {
    hat: h => {
      h.oval(0, -.2, .42, .16, C.RED); h.oval(0, -.04, .56, .2, C.RED);
      h.limb(-.48, -.03, .03, .48, -.03, .03, C.GOLD); h.oval(0, -.05, .1, .1, C.GOLD);
    },
    props: s => {
      apricotTree(s, .115, 1.3); apricotTree(s, .89, 1.12, -1);
      [[.3, 2, .85], [.7, 5, .95]].forEach(([f, y, k], i) => lantern(s, f, y, k, i));
    },
    air: s => falling(s, 64, [C.GOLD, C.GOLD, C.ORANGE], { speed: 7, sway: 7, big: .75 }), // hoa mai rơi
  },

  'quoc-te-phu-nu-8-3': {
    hat: h => { blossom(h, .56, -.02, .3, C.PINK); blossom(h, .3, -.1, .18, C.RED); },
    props: s => [.04, .08, .12, .16, .2, .8, .84, .88, .92, .96].forEach((f, i) => flower(s, f, 7 + (i * 5) % 9, [C.PINK, C.RED, C.PURPLE][i % 3], i, true)),
    air: s => falling(s, 36, [C.PINK, C.LIGHT], { speed: 6, sway: 7, big: .4 }),
  },

  'giai-phong-30-4': {
    hat: headband,
    props: s => { flag(s, .06, .9); flag(s, .8, .8); for (let i = 0; i < 5; i++) dove(s, i); },
  },

  'quoc-te-lao-dong-1-5': {
    hat: h => {
      h.poly(Array.from({ length: 13 }, (_, i) => [-Math.cos(i * Math.PI / 12) * .56, .1 - Math.sin(i * Math.PI / 12) * .56]), C.GOLD); h.limb(0, -.44, .055, 0, .02, .055, C.ORANGE);
      h.limb(-.68, .1, .07, .68, .1, .07, C.ORANGE);
    },
    props: s => { gear(s, .13, .34, 13, 1, C.CLOUD); gear(s, .245, .52, 8, -1.6, C.GOLD); gear(s, .87, .3, 11, -1, C.CLOUD); gear(s, .95, .5, 7, 1.6, C.ORANGE); },
  },

  'quoc-khanh-2-9': {
    hat: headband,
    props: s => { flag(s, .05, 1.25); balloon(s, .82, .42, C.RED, 0); balloon(s, .89, .3, C.GOLD, 1); balloon(s, .95, .46, C.RED, 2); },
    air: s => fireworks(s, 2),
  },

  'phu-nu-viet-nam-20-10': {
    hat: h => { // nón lá
      h.poly([[-1, .16], [0, -.56], [1, .16]], C.MOON);
      for (const k of [.35, .65]) h.limb(-k, .16 - (1 - k) * .72, .018, k, .16 - (1 - k) * .72, .018, C.ORANGE);
      h.limb(-1, .16, .03, 1, .16, .03, C.ORANGE);
    },
    props: s => [.05, .1, .15, .2, .81, .86, .91, .96].forEach((f, i) => flower(s, f, 8 + (i * 5) % 8, i % 2 ? C.RED : C.PINK, i)),
    air: s => falling(s, 34, [C.RED, C.PINK], { speed: 6, sway: 7, big: .5 }),
  },

  halloween: {
    hat: h => {
      h.poly([[-.44, .02], [-.12, -.5], [.22, -.9], [.18, -.46], [.44, .02]], C.NAVY);
      h.limb(-.36, -.07, .06, .36, -.07, .06, C.ORANGE); h.oval(0, .06, .84, .1, C.NAVY);
    },
    props: s => { for (let i = 0; i < 6; i++) bat(s, i); pumpkin(s, .09, 1.2, 0); pumpkin(s, .2, .8, 1); pumpkin(s, .88, 1.05, 2); },
  },

  noel: {
    hat: h => {
      h.poly([[-.42, .02], [-.16, -.52], [.2, -.72], [.6, -.44], [.3, -.42], [.44, .02]], C.RED);
      h.oval(.62, -.4, .13, .13, C.MOON); h.limb(-.44, .03, .1, .44, .03, .1, C.MOON);
    },
    props: s => { pine(s, .07, 1.15); pine(s, .18, .8); pine(s, .84, .85); pine(s, .94, 1.2); },
    air: s => falling(s, 90, [C.LIGHT], { speed: 8, sway: 3, glyphs: [G.FULL, G.PLUS, G.FULL, G.X], big: .15 }),
  },

  'sinh-nhat-ton-capital': {
    hat: partyHat(C.PINK, C.GOLD),
    props: s => {
      [[.08, .4, C.RED], [.14, .26, C.GOLD], [.2, .46, C.GREEN], [.82, .36, C.PINK], [.89, .24, C.GOLD], [.95, .42, C.RED]].forEach(([f, y, c], i) => balloon(s, f, y, c, i));
      cake(s, .87, 1);
    },
    air: s => falling(s, 60, [C.GOLD, C.PINK, C.GREEN, C.RED, C.LIGHT], { speed: 10, sway: 5 }),
  },
};
