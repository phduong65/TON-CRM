'use strict';
// Gắn cảnh vào một khung bất kỳ: const canh = NY.mount(phanTu); canh.seek(t); canh.calm(true); canh.pause(true)
(() => {
  const { SYM, COL, PALETTE, hash, WORLD, plot } = NY;
  const VS = `#version 300 es
  void main(){ vec2 p=vec2((gl_VertexID<<1)&2, gl_VertexID&2); gl_Position=vec4(p*2.-1.,0,1); }`;
  const FS = `#version 300 es
  precision highp float; precision highp int;
  uniform highp usampler2D grid; uniform float cell, height, horizon; uniform vec3 pal[28]; uniform vec4 flash[6]; out vec4 o;
  float box(vec2 p, float r){ vec2 d=abs(p)-r; return max(d.x,d.y); }
  float shape(int s, vec2 p){
    float r=length(p);
    if(s==1) return r-.2;
    if(s==2) return abs(r-.2)-.07;
    if(s==3) return abs(r-.32)-.08;
    if(s==4) return min(abs(r-.34)-.07, r-.12);
    if(s==5) return abs(box(p,.3))-.07;
    if(s==6) return min(abs(box(p,.34))-.07, box(p,.11));
    if(s==7) return box(p,.34);
    if(s==8){ vec2 q=abs(vec2(p.x+p.y,p.x-p.y))*.707; return min(max(q.x-.07,q.y-.4), max(q.y-.07,q.x-.4)); }
    if(s==9) return min(max(abs(p.x)-.13,abs(p.y)-.48), max(abs(p.y)-.13,abs(p.x)-.48));
    return box(p,.47);
  }
  void main(){
    vec2 px=vec2(gl_FragCoord.x, height-gl_FragCoord.y);
    float y=px.y/height, h=horizon, k=y/h;
    vec3 a=vec3(.027,.047,.125), b=vec3(.063,.11,.255), c=vec3(.125,.25,.50), d=vec3(.46,.44,.50);
    bool water=y>=h;
    vec3 bg = water ? mix(vec3(.07,.13,.27), vec3(.02,.04,.11), (y-h)/(1.-h))
      : k<.5 ? mix(a,b,k*2.) : k<.84 ? mix(b,c,(k-.5)/.34) : mix(c,d,pow((k-.84)/.16,1.6));
    vec3 light=vec3(0), sky=vec3(0);
    for(int i=0;i<6;i++){
      if(flash[i].z<=0.) continue;
      vec2 at=flash[i].xy*cell; if(water) at.y=2.*h*height-at.y*.7;
      float q=length((px-at)/vec2(1., water?1.6:1.))/height;
      vec3 tint=pow(pal[int(flash[i].w)], vec3(1.8))*flash[i].z;
      sky+=tint*(.24*exp(-q*q*60.)+.05*exp(-q*3.));
      light+=tint*.75*exp(-q*1.7);
    }
    bg+=sky*(water?.45:1.);
    bg+=(fract(sin(dot(px,vec2(12.9898,78.233)))*43758.5453)-.5)/128.;
    ivec2 id=ivec2(px/cell), last=textureSize(grid,0)-1;
    uvec4 g=texelFetch(grid, id, 0);
    vec3 halo=vec3(0);                                               // quầng sáng quanh từng hạt pháo
    for(int i=-1;i<=1;i++) for(int j=-1;j<=1;j++){
      ivec2 n=clamp(id+ivec2(i,j), ivec2(0), last);
      uvec4 q=texelFetch(grid, n, 0);
      if(q.r==0u||q.b<20u) continue;
      vec2 away=px/cell-vec2(n)-.5;
      halo+=pal[int(q.b)]*float(q.g)/255.*exp(-dot(away,away)*1.5);
    }
    if(g.r>0u){
      float size=max(float(g.a)/255., .2);
      vec2 p=(fract(px/cell)-.5)/size;
      float cover=clamp(.5-shape(int(g.r),p)*cell*size, 0., 1.);
      vec3 col=pal[int(g.b)];
      if(g.b<20u) col=col*(.95+light*.5)+light*.06;
      bg=mix(bg, col, cover*float(g.g)/255.);
    }
    if(!water && (g.r==0u||g.b>=20u)) bg+=halo*(g.r==0u ? .34 : .10);
    o=vec4(bg,1);
  }`;

  function createGL(canvas) {
    const gl = canvas.getContext('webgl2', { antialias: false });
    if (!gl) return null;
    const prog = gl.createProgram();
    for (const [type, src] of [[gl.VERTEX_SHADER, VS], [gl.FRAGMENT_SHADER, FS]]) {
      const s = gl.createShader(type);
      gl.shaderSource(s, src); gl.compileShader(s); gl.attachShader(prog, s);
    }
    gl.linkProgram(prog);
    if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) return null;
    gl.useProgram(prog);
    gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
    gl.pixelStorei(gl.UNPACK_ALIGNMENT, 1);
    const at = (n) => gl.getUniformLocation(prog, n);
    gl.uniform3fv(at('pal'), PALETTE);
    return { gl, cell: at('cell'), height: at('height'), horizon: at('horizon'), flash: at('flash') };
  }

  NY.mount = (host, { start = 1.4, still = 11.44, year = '2027' } = {}) => {
    const canvas = host.appendChild(document.createElement('canvas'));
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', 'Pháo hoa năm mới trên sông Sài Gòn, bên Chợ Bến Thành, Nhà thờ Đức Bà, Bưu điện, UBND Thành phố, Bitexco, Landmark 81 và cầu Ba Son');
    const view = createGL(canvas);
    if (!view) { canvas.remove(); return null; }                     // khung giữ nền tĩnh của CSS
    const { gl } = view;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const g = { cols: 0, rows: 0, ground: 0, data: null, pan: false, year: String(year) };
    const flashData = new Float32Array(24);
    let cell, sky, width, stars, time = start, prev = null, paused = false, visible = true, banner = false;
    let calm = 0, calmTarget = 0, extra = [], clicks = 0;

    function resize() {
      const w = host.clientWidth, h = host.clientHeight;
      if (!w || !h) return;
      const dpr = Math.min(devicePixelRatio || 1, 2);
      canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr);
      banner = h < 200;                                              // dải ngang nhỏ: một khung tĩnh
      g.pan = !banner && w < 700;
      const low = h < 480 && !g.pan, share = banner ? 0.88 : g.pan ? 0.82 : low ? 0.85 : 0.77;
      cell = Math.max(1, Math.floor(g.pan ? Math.min(canvas.width / 170, canvas.height * share / 128) : Math.min(canvas.width / WORLD, canvas.height * share / (low ? 128 : 138)) + 0.1));
      g.cols = Math.ceil(canvas.width / cell); g.rows = Math.ceil(canvas.height / cell);
      g.ground = Math.floor(g.rows * share);
      g.data = new Uint8Array(g.cols * g.rows * 4);
      width = Math.max(g.cols, WORLD);
      sky = NY.buildSkyline(width, g.ground);
      stars = [];
      for (let i = 0; i < g.cols * g.ground / 260; i++) stars.push([Math.floor(hash(i, 1) * g.cols), Math.floor(hash(i, 2) ** 1.6 * g.ground * 0.7), hash(i, 3)]);
      extra = [];
      gl.viewport(0, 0, canvas.width, canvas.height);
      draw();
    }

    function draw() {
      if (!sky) return;                                              // khung đang ẩn, chưa đo được
      const t = banner || reduced.matches ? still : time;
      const { cols, rows, ground, data } = g;
      const cam = Math.round((width - cols) * (0.5 - 0.5 * Math.cos(t * 0.13 + 1.4))); // màn hẹp: lia chậm qua các địa danh
      const toWorld = cam - sky.off;
      data.fill(0);
      for (const [x, y, s] of stars) plot(g, x, y, SYM.dot, 70 + 70 * s + 50 * Math.sin(t * 1.7 + s * 40), COL.cream, 200);
      const flashes = NY.drawFireworks(g, t, 1 - 0.72 * calm, extra);
      for (let y = 0; y < ground; y++) {
        for (let x = 0; x < cols; x++) {
          const s = (y * width + x + cam) * 4;
          if (!sky.buf[s]) continue;
          const i = (y * cols + x) * 4;
          data[i] = sky.buf[s]; data[i + 1] = sky.buf[s + 1]; data[i + 2] = sky.buf[s + 2]; data[i + 3] = sky.buf[s + 3];
        }
      }
      NY.drawWater(g, t, toWorld);
      NY.drawStreet(g, t, toWorld);
      flashData.fill(0);
      flashes.forEach((f, i) => flashData.set(f, i * 4));
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA8UI, cols, rows, 0, gl.RGBA_INTEGER, gl.UNSIGNED_BYTE, data);
      gl.uniform1f(view.cell, cell); gl.uniform1f(view.height, canvas.height);
      gl.uniform1f(view.horizon, ground * cell / canvas.height); gl.uniform4fv(view.flash, flashData);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
    }

    const seek = (t) => { time = t; extra = extra.filter((s) => t >= s.t0 && t - s.t0 < 4); draw(); };
    function frame(now) {
      requestAnimationFrame(frame);
      const dt = prev === null ? 0 : Math.min(0.05, (now - prev) / 1000);
      prev = now;
      if (!sky || paused || !visible || banner || reduced.matches) return;
      calm += Math.sign(calmTarget - calm) * Math.min(Math.abs(calmTarget - calm), dt);  // đổi êm trong 1 giây
      seek(time + dt * (1 - 0.5 * calm));                            // cộng dồn thời gian nên không nhảy hình
    }
    canvas.addEventListener('click', (e) => {
      if (banner || paused || reduced.matches) return;
      const r = canvas.getBoundingClientRect();
      extra.push(NY.userShell(g, (e.clientX - r.left) / r.width * g.cols, Math.min(g.ground - 12, (e.clientY - r.top) / r.height * g.rows), time, clicks++));
    });
    canvas.addEventListener('webglcontextlost', () => { canvas.hidden = true; }); // lộ ảnh tĩnh phía dưới
    new ResizeObserver(resize).observe(host);
    new IntersectionObserver(([e]) => { visible = e.isIntersecting; }).observe(host);
    reduced.addEventListener('change', draw);
    resize();
    requestAnimationFrame(frame);
    return {
      seek, canvas, calm: (on) => { calmTarget = on ? 1 : 0; }, pause: (on) => { paused = on; },
      get moving() { return !banner && !reduced.matches; }, state: () => ({ time, calm, paused, cols: g.cols, rows: g.rows, cell })
    };
  };
})();
