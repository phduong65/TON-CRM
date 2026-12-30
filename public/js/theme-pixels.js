// Dashboard: ô vuông theo con trỏ trong khối đang rê chuột, màu pha từ màu nhấn của chủ đề (--theme-accent).
const HOSTS = '.card, .dash-hero, .dashboard-personal-banner > div, section.rounded-2xl, .dashboard-overview-kpis > *';
const TEXT = 'h1, h2, h3, h4, p, a, button, label, td, th, li, span, dt, dd';
const MAX_AREA = 2.5e6; // khối quá lớn (bảng dài) thì bỏ qua để không tốn máy

export function start(Pixels, root) {
  if (!root || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const made = new Map(), probe = document.createElement('i');
  probe.hidden = true; root.append(probe);
  const resolve = css => { probe.style.color = ''; probe.style.color = css; return getComputedStyle(probe).color; };
  const pen = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  const rgba = css => { pen.clearRect(0, 0, 1, 1); pen.fillStyle = css; pen.fillRect(0, 0, 1, 1); return pen.getImageData(0, 0, 1, 1).data; };

  // Nền sáng: màu chủ đề pha loãng. Nền tối hoặc nền màu: màu chủ đề pha trắng để vẫn nhìn thấy.
  function palette(host) {
    const [r, g, b, a] = rgba(getComputedStyle(host).backgroundColor);
    const dark = a > 128 ? .299 * r + .587 * g + .114 * b < 140 : document.documentElement.classList.contains('dark');
    const ink = dark ? 'color-mix(in srgb, var(--theme-accent) 30%, white)' : 'var(--theme-accent)';
    return (dark ? [12, 20, 30, 42] : [10, 18, 28, 42]).map(k => resolve(`color-mix(in srgb, ${ink} ${k}%, transparent)`));
  }

  root.addEventListener('pointerover', e => {
    const host = e.target.closest?.(HOSTS);
    if (!host || !root.contains(host) || host.offsetWidth * host.offsetHeight > MAX_AREA) return;
    host.classList.add('px-host');
    let pixels = made.get(host);
    if (!pixels) {
      pixels = new Pixels(host, { colors: palette(host), radius: 70, quiet: TEXT, mute: .45 });
      pixels.onidle = () => { if (pixels.x === null) host.classList.remove('px-host'); };
      made.set(host, pixels);
    }
    pixels.resize();
  });
  // Đổi sáng/tối hay đổi chủ đề khi trang đang mở: lấy lại màu.
  new MutationObserver(() => made.forEach((p, host) => { p.colors = palette(host); }))
    .observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'style'] });
}
