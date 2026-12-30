// Máy vẽ lưới WebGL2: mỗi ô 4 byte (ký hiệu, độ đậm, màu, cỡ) trong một texture NEAREST.
import { PALETTE, SKY, rgb } from './looks.js';

const VERT = `#version 300 es
void main(){ vec2 p=vec2((gl_VertexID<<1)&2,gl_VertexID&2); gl_Position=vec4(p*2.-1.,0.,1.); }`;

const FRAG = `#version 300 es
precision highp float; precision highp usampler2D;
uniform usampler2D uGrid; uniform vec2 uRes; uniform float uCell; uniform vec3 uPal[16]; uniform vec3 uSky[4];
uniform float uHorizon;
uniform highp isampler2D uShift; uniform vec4 uHot; uniform int uReach;
out vec4 o;
float box(vec2 p,float r){ vec2 d=abs(p)-r; return max(d.x,d.y); }
float glyph(int g,vec2 p,float s){
  float w=.075;
  if(g==1) return length(p)-.11*s;
  if(g==2) return abs(length(p)-.17*s)-w*.8;
  if(g==3) return abs(length(p)-.29*s)-w;
  if(g==4) return min(abs(length(p)-.32*s)-w,length(p)-.12*s);
  if(g==5) return abs(box(p,.29*s))-w;
  if(g==6) return min(abs(box(p,.33*s))-w,box(p,.13*s));
  if(g==7) return box(p,.36*s);
  if(g==8){ vec2 q=abs(vec2(p.x+p.y,p.x-p.y))*.7071; return max(min(q.x,q.y)-w,max(q.x,q.y)-.36*s); }
  if(g==9){ vec2 q=abs(p); return max(min(q.x,q.y)-w,max(q.x,q.y)-.34*s); }
  if(g==10) return box(p,.44*s);
  return box(p,.5);
}
float grain(vec2 p){ return fract(sin(dot(p,vec2(12.9898,78.233)))*43758.5453); }
void paint(inout vec3 c,uvec4 q,vec2 p){
  if(q.r==0u) return;
  float a=clamp(.5-glyph(int(q.r),p,float(q.a)/128.)*uCell,0.,1.);
  c=mix(c,uPal[q.b],a*float(q.g)/255.);
}
void main(){
  vec2 px=vec2(gl_FragCoord.x,uRes.y-gl_FragCoord.y);
  float v=clamp(px.y/uRes.y/uHorizon,0.,1.)*3.;
  vec3 c=v<1.?mix(uSky[0],uSky[1],v):v<2.?mix(uSky[1],uSky[2],v-1.):mix(uSky[2],uSky[3],v-2.);
  vec2 at=px/uCell; ivec2 cell=ivec2(floor(at));
  if(at.x>uHot.x&&at.y>uHot.y&&at.x<uHot.z&&at.y<uHot.w){
    // Vùng đang bị khuấy: tìm trong các ô lân cận xem ô nào đã trôi tới điểm ảnh này.
    ivec2 size=textureSize(uGrid,0);
    for(int j=-uReach;j<=uReach;j++) for(int i=-uReach;i<=uReach;i++){
      ivec2 n=cell+ivec2(i,j);
      if(n.x<0||n.y<0||n.x>=size.x||n.y>=size.y) continue;
      paint(c,texelFetch(uGrid,n,0),at-vec2(n)-.5-vec2(texelFetch(uShift,n,0).rg)/40.);
    }
  } else paint(c,texelFetch(uGrid,cell,0),fract(at)-.5);
  c+=(grain(gl_FragCoord.xy)-.5)/170.;
  o=vec4(c,1.);
}`;

function shader(gl, type, src) {
  const s = gl.createShader(type);
  gl.shaderSource(s, src); gl.compileShader(s);
  if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(s));
  return s;
}

export class Renderer {
  // Trả lỗi nếu không có WebGL2; nơi gọi phải hiện nền tĩnh thay thế.
  constructor(canvas) {
    const gl = canvas.getContext('webgl2', { alpha: false, antialias: false, preserveDrawingBuffer: true });
    if (!gl) throw new Error('Không có WebGL2');
    this.canvas = canvas; this.gl = gl;
    const p = this.prog = gl.createProgram();
    gl.attachShader(p, shader(gl, gl.VERTEX_SHADER, VERT));
    gl.attachShader(p, shader(gl, gl.FRAGMENT_SHADER, FRAG));
    gl.linkProgram(p);
    if (!gl.getProgramParameter(p, gl.LINK_STATUS)) throw new Error(gl.getProgramInfoLog(p));
    gl.useProgram(p);
    this.u = n => gl.getUniformLocation(p, n);
    this.uPal = this.u('uPal'); this.uSky = this.u('uSky');
    this.tint({ pal: PALETTE.map(rgb), sky: SKY.map(rgb) });
    this.uHorizon = this.u('uHorizon');
    gl.bindVertexArray(gl.createVertexArray());
    ['uGrid', 'uShift'].forEach((name, unit) => {
      gl.activeTexture(gl.TEXTURE0 + unit); gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());
      for (const k of [gl.TEXTURE_MIN_FILTER, gl.TEXTURE_MAG_FILTER]) gl.texParameteri(gl.TEXTURE_2D, k, gl.NEAREST);
      gl.uniform1i(this.u(name), unit);
    });
    this.uHot = this.u('uHot'); this.uReach = this.u('uReach');
    gl.pixelStorei(gl.UNPACK_ALIGNMENT, 1);
  }

  resize(cssW, cssH, dpr, targetCols) {
    const { gl, canvas } = this;
    canvas.width = Math.round(cssW * dpr); canvas.height = Math.round(cssH * dpr);
    this.cell = Math.max(3, Math.round(canvas.width / targetCols));
    this.cols = Math.ceil(canvas.width / this.cell); this.rows = Math.ceil(canvas.height / this.cell);
    this.grid = new Uint8Array(this.cols * this.rows * 4);
    gl.viewport(0, 0, canvas.width, canvas.height);
    gl.uniform2f(this.u('uRes'), canvas.width, canvas.height);
    gl.uniform1f(this.u('uCell'), this.cell);
    gl.activeTexture(gl.TEXTURE1);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RG8I, this.cols, this.rows, 0, gl.RG_INTEGER, gl.BYTE, null);
    gl.activeTexture(gl.TEXTURE0);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA8UI, this.cols, this.rows, 0, gl.RGBA_INTEGER, gl.UNSIGNED_BYTE, null);
  }

  // Đổi màu theo giờ và thời tiết: pal 16 màu, sky 4 nấc từ trên xuống.
  tint({ pal, sky }) {
    this.gl.uniform3fv(this.uPal, pal.flat()); this.gl.uniform3fv(this.uSky, sky.flat());
  }

  // ripple: { shift, hot: [x0,y0,x1,y1], reach } khi có tương tác, bỏ trống khi lưới đứng yên.
  draw(horizon, ripple) {
    const { gl } = this;
    if (ripple) {
      gl.activeTexture(gl.TEXTURE1);
      gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, this.cols, this.rows, gl.RG_INTEGER, gl.BYTE, ripple.shift);
      gl.activeTexture(gl.TEXTURE0);
    }
    gl.uniform4fv(this.uHot, ripple ? ripple.hot : [0, 0, 0, 0]);
    gl.uniform1i(this.uReach, ripple ? ripple.reach : 0);
    gl.texSubImage2D(gl.TEXTURE_2D, 0, 0, 0, this.cols, this.rows, gl.RGBA_INTEGER, gl.UNSIGNED_BYTE, this.grid);
    gl.uniform1f(this.uHorizon, horizon);
    gl.drawArrays(gl.TRIANGLES, 0, 3);
  }
}
