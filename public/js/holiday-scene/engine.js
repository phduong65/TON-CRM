'use strict';
// Làm ảnh banner cử động: WebGL2 uốn đúng từng vùng của ảnh (cờ, đèn lồng, cánh bướm, mặt nước…),
// canvas 2D phủ trên vẽ hạt bay. Mọi chuyển động là hàm của thời gian, không tích luỹ trạng thái.
window.HolidayScene = (() => {
  const TYPES = { base: 0, flag: 1, sway: 2, flap: 3, bob: 4, water: 5, burst: 6, flame: 7, glow: 8 };
  const TAU = Math.PI * 2;
  const hash = (i, k) => { const s = Math.sin(i * 127.1 + k * 311.7) * 43758.5453; return s - Math.floor(s); };
  const mix = (a, b, t) => a + (b - a) * t;
  const clamp01 = (v) => Math.min(1, Math.max(0, v));

  const VERT = `#version 300 es
  uniform vec4 box; uniform vec4 fit;            // box: tâm + nửa cạnh (uv ảnh); fit: uv → khung nhìn
  out vec2 uv;
  void main(){
    vec2 c=vec2(gl_VertexID&1, gl_VertexID>>1)*2.-1.;
    uv=box.xy+c*box.zw;
    vec2 s=uv*fit.xy+fit.zw;
    gl_Position=vec4(s.x*2.-1., 1.-s.y*2., 0, 1);
  }`;
  const FRAG = `#version 300 es
  precision highp float;
  uniform sampler2D img; uniform int type; uniform vec4 box; uniform vec4 fx; uniform vec2 pivot; uniform vec3 color; uniform float t, asp;
  in vec2 uv; out vec4 o;                        // fx: biên độ, tốc độ, pha, độ ổn định
  float edge(float v){ return 1.-smoothstep(.7,1.,abs(v)); }
  void main(){
    if(type==0){ o=vec4(texture(img,uv).rgb,1); return; }
    vec2 l=(uv-box.xy)/box.zw;
    float w=t*fx.y+fx.z;
    if(type==8){
      float n=.55*sin(w*2.1)+.3*sin(w*5.3+1.7)+.15*sin(w*11.9+.4);
      float d=dot(l,l);
      o=vec4(color*fx.x*mix(.5+.5*n,.7+.3*n,fx.w)*exp(-d*4.)*(1.-smoothstep(.6,1.,d)),0); return;
    }
    float m=edge(l.x)*edge(l.y), shade=1.;
    vec2 p=uv;
    if(type==1){
      float u=clamp(l.x*.5+.5,0.,1.), k=u*7.5-w*3.4+l.y*.7;
      p.y+=sin(k)*box.w*.13*fx.x*u;
      p.x+=cos(k*.9)*box.z*.035*fx.x*u;
      shade=1.+cos(k)*.15*u;
    } else if(type==2){
      float a=radians(fx.x)*(sin(w*1.25)+.25*sin(w*2.9+1.));
      vec2 q=(uv-pivot)*vec2(asp,1.);
      p=pivot+vec2(cos(a)*q.x-sin(a)*q.y, sin(a)*q.x+cos(a)*q.y)/vec2(asp,1.);
    } else if(type==3){
      float beat=sin(w*5.5), open=1.-fx.x*(.5+.5*beat);
      p.x=pivot.x+(uv.x-pivot.x)/open;
      shade=1.-.12*(.5+.5*beat);
      m=edge(l.y)*(1.-smoothstep(.82,1.,abs(l.x)));
    } else if(type==4){
      p-=vec2(.35*sin(w*.9),sin(w*1.4))*fx.x*vec2(.01,.016);
    } else if(type==5){
      float n=sin(uv.y*230.-w*1.7+sin(uv.x*46.+w*.6)*1.4)+.6*sin(uv.y*410.+uv.x*70.+w*2.3);
      p+=vec2(n*.0017,sin(uv.x*90.+w*1.2)*.0011)*fx.x;
      vec3 c=texture(img,p).rgb;
      float lum=dot(c,vec3(.3,.59,.11));
      float spark=pow(.5+.5*sin(uv.x*340.+n*2.1+w*2.6),14.)*pow(.5+.5*sin(uv.y*520.-w*1.9),6.);
      c+=vec3(1.,.8,.5)*spark*smoothstep(.22,.6,lum)*.75;
      o=vec4(c*m,m); return;
    } else if(type==6){
      vec3 c=texture(img,uv).rgb;
      float r=length(l), cyc=fract(w*.22);
      float ring=exp(-pow((r-cyc*1.5)*3.2,2.)), lit=smoothstep(.42,.85,max(c.r,c.g));
      float tw=.75+.25*sin(w*9.+l.x*21.+l.y*17.);
      m*=1.-smoothstep(.75,1.,r);
      c*=1.+lit*(ring*1.1*tw-.42*(1.-ring)*smoothstep(.1,.5,cyc));
      o=vec4(c*m,m); return;
    } else if(type==7){
      float up=clamp(.5-l.y*.5,0.,1.);
      p.x+=(sin(w*7.+l.y*3.)+.5*sin(w*13.1))*box.z*.16*up;
      p.y+=(sin(w*5.3)*.5+.5*sin(w*9.7+1.))*box.w*.12*up;
      shade=1.04+.06*sin(w*11.);
    }
    o=vec4(texture(img,p).rgb*shade*m,m);
  }`;

  function program(gl) {
    const pr = gl.createProgram();
    for (const [kind, src] of [[gl.VERTEX_SHADER, VERT], [gl.FRAGMENT_SHADER, FRAG]]) {
      const s = gl.createShader(kind);
      gl.shaderSource(s, src); gl.compileShader(s); gl.attachShader(pr, s);
    }
    gl.linkProgram(pr);
    if (!gl.getProgramParameter(pr, gl.LINK_STATUS)) return null;
    gl.useProgram(pr);
    const u = {};
    for (const n of ['box', 'fit', 'type', 'fx', 'pivot', 'color', 't', 'asp']) u[n] = gl.getUniformLocation(pr, n);
    return u;
  }

  // ---- hạt bay ----
  const petal = (c, s, a, b) => {
    const g = c.createLinearGradient(0, -s, 0, s);
    g.addColorStop(0, a); g.addColorStop(1, b);
    c.fillStyle = g;
    c.beginPath(); c.moveTo(0, -s); c.bezierCurveTo(s * 0.95, -s * 0.5, s * 0.7, s * 0.7, 0, s); c.bezierCurveTo(-s * 0.7, s * 0.7, -s * 0.95, -s * 0.5, 0, -s); c.fill();
  };
  const DRAW = {
    lotus: (c, s) => petal(c, s, '#ff8fbb', '#ffe3ec'),
    tulip: (c, s, i) => petal(c, s, ['#ff7f9e', '#ffa37f', '#c58bf0'][i % 3], ['#ffc2cf', '#ffd9b8', '#ead2ff'][i % 3]),
    heart: (c, s, i) => {
      c.fillStyle = ['#ff7f9e', '#ffb0a0', '#c58bf0'][i % 3];
      c.beginPath(); c.moveTo(0, s); c.bezierCurveTo(-s * 1.7, -s * 0.1, -s * 0.8, -s * 1.3, 0, -s * 0.45); c.bezierCurveTo(s * 0.8, -s * 1.3, s * 1.7, -s * 0.1, 0, s); c.fill();
    },
    mai: (c, s) => {
      c.fillStyle = '#ffd02e';
      for (let k = 0; k < 5; k++) { const a = k * TAU / 5; c.beginPath(); c.ellipse(Math.cos(a) * s * 0.58, Math.sin(a) * s * 0.58, s * 0.52, s * 0.4, a, 0, TAU); c.fill(); }
      c.fillStyle = '#e07a12'; c.beginPath(); c.arc(0, 0, s * 0.24, 0, TAU); c.fill();
    },
    confetti: (c, s, i) => { c.fillStyle = ['#ffc24a', '#5f8bff', '#c9d6ff', '#ff9db0', '#ffe3a3'][i % 5]; c.fillRect(-s * 0.55, -s, s * 1.1, s * 2); },
    leaf: (c, s, i) => {
      c.fillStyle = ['#e8741c', '#c9470f', '#f0a02c'][i % 3];
      c.beginPath();
      for (let k = 0; k <= 10; k++) { const a = -Math.PI / 2 + k * TAU / 10, r = s * (k % 2 ? 0.5 : 1.15); c[k ? 'lineTo' : 'moveTo'](Math.cos(a) * r, Math.sin(a) * r); }
      c.fill();
      c.strokeStyle = '#7a2c08'; c.lineWidth = s * 0.12; c.beginPath(); c.moveTo(0, -s * 0.5); c.lineTo(0, s * 1.5); c.stroke();
    },
  };
  const bat = (c, s, beat) => {
    const y = -s * 0.75 * beat;
    c.fillStyle = '#120a26';
    c.beginPath(); c.moveTo(0, -s * 0.2);
    for (const d of [1, -1]) {
      c.moveTo(0, -s * 0.25); c.quadraticCurveTo(d * s * 0.6, y - s * 0.55, d * s * 1.7, y);
      c.quadraticCurveTo(d * s * 1.25, y * 0.6 + s * 0.02, d * s * 1.1, y * 0.5 + s * 0.38);
      c.quadraticCurveTo(d * s * 0.7, s * 0.1, d * s * 0.5, s * 0.42); c.quadraticCurveTo(d * s * 0.25, s * 0.2, 0, s * 0.5);
    }
    c.fill();
    c.beginPath(); c.ellipse(0, 0, s * 0.2, s * 0.42, 0, 0, TAU); c.fill();
    c.beginPath(); c.moveTo(-s * 0.17, -s * 0.25); c.lineTo(-s * 0.13, -s * 0.62); c.lineTo(0, -s * 0.38); c.lineTo(s * 0.13, -s * 0.62); c.lineTo(s * 0.17, -s * 0.25); c.fill();
  };
  const dotSprite = (rgb, core = 0) => {
    const k = document.createElement('canvas'); k.width = k.height = 64;
    const c = k.getContext('2d'), g = c.createRadialGradient(32, 32, 0, 32, 32, 32);
    g.addColorStop(0, `rgba(${rgb},1)`); g.addColorStop(core, `rgba(${rgb},1)`); g.addColorStop(Math.max(0.25, core + 0.2), `rgba(${rgb},.55)`); g.addColorStop(1, `rgba(${rgb},0)`);
    c.fillStyle = g; c.fillRect(0, 0, 64, 64);
    return k;
  };

  function mount(host, name, { focus = [0.5, 0.5], start = 3 } = {}) {
    const scene = window.HolidayScenes[name], img = host.querySelector('img');
    if (!scene || !img) return null;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const glc = document.createElement('canvas'), air = document.createElement('canvas');
    const gl = glc.getContext('webgl2', { alpha: true, antialias: false, powerPreference: 'low-power' });
    if (!gl) return null;                                            // ảnh tĩnh vẫn nằm bên dưới
    const u = program(gl), c = air.getContext('2d');
    if (!u) return null;
    for (const k of [glc, air]) { k.setAttribute('aria-hidden', 'true'); k.hidden = true; }
    img.after(glc, air);

    const sprites = { ember: dotSprite('255,170,70'), mote: dotSprite('255,214,130'), snow: dotSprite('255,255,255', 0.35), fog: dotSprite('150,120,215'), steam: dotSprite('255,244,228') };
    const asp0 = () => img.naturalWidth / img.naturalHeight;
    let W = 0, H = 0, dpr = 1, fit = [1, 1, 0, 0], unit = 1, ready = false, lost = false;
    let time = start, prev = null, raf = 0, paused = false, visible = true, calm = 0, calmTarget = 0, clicks = [];

    const px = (x) => (x / 100 * fit[0] + fit[2]) * W, py = (y) => (y / 100 * fit[1] + fit[3]) * H;

    function load() {
      gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, img);
      gl.generateMipmap(gl.TEXTURE_2D);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
      gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
      ready = true;
      resize();
    }

    function resize() {
      W = host.clientWidth; H = host.clientHeight;
      if (!W || !H || !ready) return;
      dpr = Math.min(devicePixelRatio || 1, 1.5);
      for (const k of [glc, air]) { k.width = Math.round(W * dpr); k.height = Math.round(H * dpr); }
      const a = asp0(), iw = Math.max(W, H * a), ih = iw / a;        // cùng phép cắt với object-fit: cover
      fit = [iw / W, ih / H, (W - iw) * focus[0] / W, (H - ih) * focus[1] / H];
      unit = Math.sqrt(W * H) / 900;
      gl.viewport(0, 0, glc.width, glc.height);
      draw();
      sync();
    }

    function part(p, i) {
      const glow = p.type === 'glow', a = asp0();
      gl.uniform1i(u.type, TYPES[p.type]);
      gl.uniform4f(u.box, p.x / 100, p.y / 100, p.rx / 100, (glow ? p.rx * a : p.ry) / 100);
      gl.uniform4f(u.fx, p.amp, p.speed || 1, hash(i, 3) * TAU, p.steady || 0);
      if (p.px !== undefined) gl.uniform2f(u.pivot, p.px / 100, p.py / 100);
      if (glow) gl.uniform3fv(u.color, p.color);
      gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
    }

    function falling(kind, i, n, t, alpha) {
      const near = hash(i, 5), size = mix(5, 12, near) * mix(0.75, 1.1, clamp01(unit));
      const fall = mix(0.045, 0.085, near), y = (hash(i, 1) + t * fall) % 1.16 - 0.08;
      const x = (hash(i, 2) + 0.05 * Math.sin(t * 0.5 + i) - t * 0.012 * (0.4 + near) + 9) % 1.1 - 0.05;
      place(kind, i, x * W, y * H, size, t, alpha * mix(0.7, 0.95, near));
    }
    function place(kind, i, x, y, s, t, alpha) {
      const spin = t * mix(0.4, 1.2, hash(i, 6)) + i, tilt = kind === 'confetti' ? Math.cos(t * 3 + i * 2) : mix(0.45, 1, 0.5 + 0.5 * Math.cos(t * 1.3 + i));
      c.globalAlpha = alpha;
      c.save(); c.translate(x, y); c.rotate(kind === 'heart' ? 0.25 * Math.sin(spin) : spin * 0.7); c.scale(kind === 'heart' ? 1 : tilt, 1);
      DRAW[kind](c, s, i);
      c.restore();
    }
    const dot = (kind, x, y, r, alpha) => { if (alpha <= 0.01) return; c.globalAlpha = Math.min(1, alpha); c.drawImage(sprites[kind], x - r, y - r, r * 2, r * 2); };

    const AIR = {
      snow(i, n, t, k) {
        const near = hash(i, 5) ** 2, y = (hash(i, 1) + t * mix(0.035, 0.11, near)) % 1.06 - 0.03;
        const x = (hash(i, 2) + 0.025 * Math.sin(t * 0.6 + i * 1.7) + 9) % 1;
        dot('snow', x * W, y * H, mix(2.2, 8, near), mix(0.55, 0.9, hash(i, 4)) * k);
      },
      ember(i, n, t, k) {
        const life = (hash(i, 1) + t * mix(0.05, 0.1, hash(i, 3))) % 1;
        dot('ember', (hash(i, 2) + 0.03 * Math.sin(t + i)) * W, (1.02 - life) * H, mix(2.5, 5.5, hash(i, 4)), Math.sin(life * Math.PI) * 0.85 * k);
      },
      mote(i, n, t, k) {
        const x = hash(i, 1) + 0.06 * Math.sin(t * 0.21 + i * 2.1), y = hash(i, 2) + 0.07 * Math.sin(t * 0.17 + i * 1.3);
        dot('mote', x * W, y * H, mix(2.5, 6.5, hash(i, 4)), clamp01(Math.sin(t * mix(0.6, 1.3, hash(i, 3)) + i * 2.4)) * 0.8 * k);
      },
      fog(i, n, t, k) {
        const x = (hash(i, 1) + t * mix(0.006, 0.013, hash(i, 3))) % 1.6 - 0.3;
        c.globalAlpha = 0.13 * k;
        c.drawImage(sprites.fog, x * W - W * 0.3, py(mix(58, 80, hash(i, 2))) - H * 0.09, W * 0.6, H * 0.18);
      },
      bat(i, n, t, k) {                                              // bay từ xa bên trái về phía trăng rồi mất hút
        const life = (hash(i, 1) + t * mix(0.035, 0.05, hash(i, 2))) % 1;
        const x = mix(-6, 62, life) + (100 - 100 / fit[0]) * 0.5 * (1 - life), y = mix(30, 11, life) + 7 * Math.sin(life * 9 + i * 2) * (1 - life) + mix(-5, 5, hash(i, 4));
        c.save(); c.translate(px(x), py(y)); c.rotate(-0.15);
        c.globalAlpha = Math.min(1, life * 8, (1 - life) * 6) * 0.95 * k;
        bat(c, mix(15, 5, life) * mix(0.7, 1.1, clamp01(unit)), Math.sin(t * 9 + i * 2)); c.restore();
      },
      heart(i, n, t, k) {
        const life = (hash(i, 1) + t * mix(0.04, 0.07, hash(i, 3))) % 1;
        place('heart', i, (hash(i, 2) + 0.03 * Math.sin(t * 0.8 + i)) * W, (1.04 - life) * H, mix(4, 8, hash(i, 4)), t, Math.sin(life * Math.PI) * 0.8 * k);
      },
    };

    // Một quả pháo: tia toả ra, rơi nhẹ và tắt; a chạy từ 0 đến 1
    function firework(x, y, r, a, seed, k) {
      if (a <= 0 || a >= 1) return;
      const rays = 30, spread = 1 - (1 - a) ** 3, tint = seed % 2 ? '255,205,110' : '255,120,80';
      c.save(); c.globalCompositeOperation = 'lighter'; c.lineCap = 'round';
      for (let i = 0; i < rays; i++) {
        const ang = i / rays * TAU + hash(i, seed) * 0.2, len = r * mix(0.62, 1, hash(i, seed + 9)) * spread;
        const ex = x + Math.cos(ang) * len, ey = y + Math.sin(ang) * len + r * 0.22 * a * a, tail = 0.72 + 0.22 * a;
        c.globalAlpha = (1 - a) ** 1.3 * k; c.strokeStyle = `rgb(${tint})`; c.lineWidth = mix(2.2, 0.9, a) * mix(0.8, 1.2, clamp01(unit));
        c.beginPath(); c.moveTo(x + (ex - x) * tail, y + (ey - y) * tail); c.lineTo(ex, ey); c.stroke();
        dot('mote', ex, ey, 4.2 * (1 - a * 0.5), (1 - a) * k);
      }
      dot('ember', x, y, r * 0.8, (1 - a) ** 4 * 0.7 * k);
      c.restore();
    }

    function drawAir(t) {
      c.setTransform(dpr, 0, 0, dpr, 0, 0);
      c.clearRect(0, 0, W, H);
      const k = 1 - 0.6 * calm, area = clamp01(mix(0.45, 1, (unit - 0.35) / 0.65));
      (scene.sky || []).forEach(([x, y], i) => {
        const span = 6.5 + i * 0.7, at = t / span + i * 0.37, a = (at % 1) * span / 2.4;
        firework(px(x), py(y), 0.12 * Math.min(W, H * 1.2), a, Math.floor(at) * 7 + i, 0.9 * k);
      });
      for (const [kind, count] of scene.air || []) {
        const n = Math.ceil(count * area);
        for (let i = 0; i < n; i++) (AIR[kind] || ((j, m, s, v) => falling(kind, j, m, s, v)))(i, n, t, k);
      }
      for (const [x, y, size] of scene.steam || []) {
        for (let i = 0; i < 6; i++) {
          const life = (i / 6 + t * 0.16) % 1, r = mix(0.7, 2.4, life) * size / 100 * fit[0] * W;
          dot('steam', px(x) + Math.sin(life * 5 + i + t * 0.4) * r * 0.5, py(y) - life * 9 * size / 100 * fit[1] * H, r, Math.sin(life * Math.PI) * 0.24 * k);
        }
      }
      clicks = clicks.filter((b) => t - b.t < 2.4);
      for (const b of clicks) {
        const a = (t - b.t) / 2.4;
        if (a < 0) continue;
        if (scene.click === 'firework') { firework(b.x, b.y, 0.13 * Math.min(W, H * 1.2), a, b.seed, 1); continue; }
        for (let i = 0; i < 12; i++) {
          const ang = i / 12 * TAU + b.seed, d = (1 - (1 - a) ** 3) * mix(35, 105, hash(i, b.seed)) * mix(0.7, 1.1, clamp01(unit));
          const x = b.x + Math.cos(ang) * d, y = b.y + Math.sin(ang) * d * 0.8 + 70 * a * a * (scene.click === 'bat' ? -1.4 : 1), al = (1 - a) ** 0.8;
          if (scene.click === 'bat') { c.save(); c.translate(x, y); c.globalAlpha = al; bat(c, 9, Math.sin(t * 11 + i)); c.restore(); }
          else if (DRAW[scene.click]) place(scene.click, i, x, y, mix(5, 9, hash(i, 4)), t * 2, al);
          else dot(scene.click, x, y, mix(3, 7, hash(i, 4)), al);
        }
      }
      c.globalAlpha = 1;
    }

    function draw() {
      if (!ready || lost || !W || !H) return;
      gl.uniform1f(u.t, time); gl.uniform1f(u.asp, asp0()); gl.uniform4f(u.fit, ...fit);
      gl.uniform1i(u.type, 0); gl.uniform4f(u.box, 0.5, 0.5, 0.5, 0.5);
      gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
      scene.parts.forEach(part);
      drawAir(time);
    }

    const running = () => ready && !lost && !paused && visible && !document.hidden && !reduced.matches && host.clientWidth > 0;
    function tick(now) {
      raf = 0;
      if (!running()) { prev = null; return; }
      const dt = prev === null ? 0 : Math.min((now - prev) / 1000, 0.05);
      prev = now;
      calm += (calmTarget - calm) * Math.min(1, dt * 3);
      time += dt * (1 - 0.5 * calm);
      draw();
      raf = requestAnimationFrame(tick);
    }
    function sync() {
      const still = reduced.matches || lost || !ready;               // giảm chuyển động: hiện đúng ảnh gốc
      glc.hidden = air.hidden = still;
      if (running() && !raf) { prev = null; raf = requestAnimationFrame(tick); }
    }

    new ResizeObserver(resize).observe(host);
    new IntersectionObserver(([e]) => { visible = e.isIntersecting; sync(); }).observe(host);
    document.addEventListener('visibilitychange', sync);
    reduced.addEventListener('change', sync);
    glc.addEventListener('webglcontextlost', () => { lost = true; sync(); });
    host.addEventListener('pointerdown', (e) => {
      if (e.target.closest('button, a') || !running()) return;
      const r = host.getBoundingClientRect();
      clicks.push({ x: e.clientX - r.left, y: e.clientY - r.top, t: time, seed: clicks.length + Math.floor(time * 10) % 97 });
      if (clicks.length > 5) clicks.shift();
    });
    if (img.complete && img.naturalWidth) load(); else img.addEventListener('load', load, { once: true });

    return {
      get moving() { return !reduced.matches && !lost; },
      pause(on) { paused = on; sync(); },
      calm(on) { calmTarget = on ? 1 : 0; },
      seek(t) { time = t; clicks = []; draw(); },
      state: () => ({ time, calm, paused, ready, lost, running: !!raf }),
    };
  }
  return { mount };
})();
