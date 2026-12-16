{{-- Hiệu ứng tuyết rơi trang trí trên mobile và desktop. --}}
<div id="xmasFall" class="xmas-fall" aria-hidden="true"></div>
<style>
    .xmas-fall { display: block; position: fixed; inset: 0; z-index: 20; overflow: hidden; pointer-events: none; }
    .xmas-fall > i { position: absolute; top: -12%; font-style: normal; line-height: 1; opacity: 0; will-change: transform, opacity;
        animation: xmas-drop var(--d, 10s) linear var(--delay, 0s) infinite; }
    .xmas-fall > i.is-snow { color: #fff; text-shadow: 0 0 3px rgb(100 140 200 / .55); }
    .xmas-fall > i.is-item { filter: drop-shadow(0 2px 2px rgb(0 0 0 / .18)); animation-name: xmas-drop-spin; }
    @media (prefers-reduced-motion: reduce) {
        .xmas-fall > i { animation-duration: var(--d, 10s) !important; animation-iteration-count: infinite !important; }
    }
    @keyframes xmas-drop {
        0% { transform: translate3d(0, 0, 0); opacity: 0; }
        8% { opacity: var(--o, .9); }
        50% { transform: translate3d(var(--sway, 18px), 56vh, 0); }
        92% { opacity: var(--o, .9); }
        100% { transform: translate3d(calc(var(--sway, 18px) * -1), 118vh, 0); opacity: 0; }
    }
    @keyframes xmas-drop-spin {
        0% { transform: translate3d(0, 0, 0) rotate(-14deg); opacity: 0; }
        8% { opacity: 1; }
        50% { transform: translate3d(var(--sway, 18px), 56vh, 0) rotate(14deg); }
        92% { opacity: 1; }
        100% { transform: translate3d(calc(var(--sway, 18px) * -1), 118vh, 0) rotate(-14deg); opacity: 0; }
    }
</style>
<script>
(function () {
    var box = document.getElementById('xmasFall');
    if (!box) return;
    var built = false;
    function r(a, b) { return a + Math.random() * (b - a); }
    function add(ch, cls, size, dur, delay, left, sway, op) {
        var el = document.createElement('i');
        el.className = cls; el.textContent = ch;
        el.style.cssText = 'left:' + left + '%;font-size:' + size + 'px;--d:' + dur + 's;--delay:-' + delay + 's;--sway:' + sway + 'px;--o:' + op;
        box.appendChild(el);
    }
    function build() {
        if (built) return;
        built = true;
        var i;
        for (i = 0; i < 26; i++) add(i % 3 ? '❄\uFE0E' : '❅\uFE0E', 'is-snow', r(12, 24), r(8, 16), r(0, 16), r(0, 100), r(-30, 30), r(.55, .95));
    }
    build();
})();
</script>
