import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import * as lucide from 'lucide';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const scanDirs = ['app', 'resources/views', 'resources/js', 'resources/css', 'public/js', 'public/html'];
const iconPattern = /\b(?:bi|ph)-[a-z0-9-]+\b/g;
// Blade can construct class names from fragments, so those variants are listed here.
const dynamicIconNames = ['bi-toggle-on', 'bi-toggle-off', 'bi-file-earmark-text-fill'];
const aliases = {
    'alarm': 'AlarmClock',
    'app': 'LayoutGrid',
    'arrow-counterclockwise': 'RotateCcw',
    'arrow-repeat': 'RefreshCw',
    'bell-slash': 'BellOff',
    'box-arrow-in-right': 'LogIn',
    'box-arrow-left': 'LogOut',
    'box-arrow-right': 'LogOut',
    'box-arrow-up-right': 'ExternalLink',
    'briefcase-x': 'BriefcaseBusiness',
    'brightness-high': 'Sun',
    'broadcast': 'Radio',
    'building-add': 'BuildingComplexPlus',
    'building-dash': 'Building2',
    'buildings': 'Building2',
    'calendar-event': 'CalendarDays',
    'calendar-month': 'CalendarDays',
    'calendar-star': 'CalendarCheck',
    'calendar-week': 'CalendarDays',
    'calendar2-check': 'CalendarCheck2',
    'calendar2-range': 'CalendarRange',
    'calendar2-week': 'CalendarDays',
    'calendar3': 'CalendarDays',
    'calendar3-week': 'CalendarDays',
    'camera-video': 'Video',
    'cash-coin': 'Coins',
    'chat-left-text': 'MessageSquareText',
    'chat-square-dots': 'MessageSquareMore',
    'check-all': 'CheckCheck',
    'check2': 'Check',
    'check2-all': 'CheckCheck',
    'check2-circle': 'CircleCheck',
    'check2-square': 'SquareCheck',
    'circle-half': 'Contrast',
    'clipboard-data': 'ClipboardList',
    'clipboard2-check': 'ClipboardCheck',
    'clipboard2-x': 'ClipboardX',
    'clock-history': 'History',
    'cup-hot': 'Coffee',
    'cloud-arrow-up': 'CloudUpload',
    'cloud-lightning-rain': 'CloudLightning',
    'cloud-rain-heavy': 'CloudRain',
    'dash-circle': 'CircleMinus',
    'diagram-3': 'Network',
    'display': 'Monitor',
    'emoji-smile': 'Smile',
    'envelope': 'Mail',
    'exclamation-circle': 'CircleAlert',
    'exclamation-octagon': 'OctagonAlert',
    'exclamation-triangle': 'TriangleAlert',
    'eye-slash': 'EyeOff',
    'file-earmark-arrow-up': 'FileUp',
    'file-earmark-bar-graph': 'FileChartColumn',
    'file-earmark-check': 'FileCheck',
    'file-earmark-excel': 'FileSpreadsheet',
    'file-earmark-plus': 'FilePlus',
    'file-earmark-spreadsheet': 'FileSpreadsheet',
    'file-earmark-text': 'FileText',
    'file-text': 'FileText',
    'floppy': 'Save',
    'gear': 'Settings',
    'geo-alt': 'MapPin',
    'google': 'FileSpreadsheet',
    'graph-up': 'TrendingUp',
    'grid-1x2': 'LayoutDashboard',
    'grid-3x3-gap': 'Grid3X3',
    'hourglass-split': 'Hourglass',
    'house-door': 'House',
    'incognito': 'VenetianMask',
    'info-circle': 'Info',
    'journal-check': 'NotebookPen',
    'journal-text': 'NotebookText',
    'journal-x': 'FileX',
    'lightning-charge': 'Zap',
    'list-ul': 'List',
    'moon-stars': 'MoonStar',
    'patch-check': 'BadgeCheck',
    'pencil-square': 'SquarePen',
    'people': 'UsersRound',
    'person': 'UserRound',
    'person-badge': 'ContactRound',
    'person-check': 'UserRoundCheck',
    'person-circle': 'CircleUserRound',
    'person-dash': 'UserRoundMinus',
    'person-gear': 'UserRoundCog',
    'person-lines': 'ContactRound',
    'person-plus': 'UserRoundPlus',
    'person-vcard': 'ContactRound',
    'person-walking': 'PersonStanding',
    'person-x': 'UserRoundX',
    'record-circle': 'CircleDot',
    'shield-exclamation': 'ShieldAlert',
    'shield-fill-check': 'ShieldCheck',
    'shield-slash': 'ShieldOff',
    'slash-circle': 'CircleOff',
    'snow': 'Snowflake',
    'sort-numeric-down': 'ArrowDown01',
    'sort-numeric-up': 'ArrowUp01',
    'speedometer2': 'Gauge',
    'three-dots': 'Ellipsis',
    'toggle-on': 'ToggleRight',
    'toggle-off': 'ToggleLeft',
    'trash3': 'Trash2',
};
const phosphorAliases = {
    'bell-ringing': 'BellRing',
    'chart-bar': 'ChartBar',
    'clock-countdown': 'Timer',
    'coins': 'Coins',
    'floppy-disk': 'Save',
    'gear': 'Settings',
    'map-pin': 'MapPin',
    'users-three': 'UsersRound',
};

function filesUnder(dir) {
    if (!fs.existsSync(dir)) return [];
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const full = path.join(dir, entry.name);
        return entry.isDirectory() ? filesUnder(full) : [full];
    });
}

const names = new Set(dynamicIconNames);
for (const dir of scanDirs) {
    for (const file of filesUnder(path.join(root, dir))) {
        if (!/\.(?:php|js|css)$/.test(file)) continue;
        if (file.endsWith('lucide-icons.css')) continue;
        const content = fs.readFileSync(file, 'utf8');
        for (const match of content.matchAll(iconPattern)) names.add(match[0]);
    }
}

function lucideName(legacy) {
    const isPhosphor = legacy.startsWith('ph-');
    const base = legacy.slice(3).replace(/-(?:fill|lg)$/, '');
    const normalized = base.split('-').map((part) => part[0].toUpperCase() + part.slice(1)).join('');
    return (isPhosphor ? phosphorAliases[base] : aliases[base]) ?? normalized;
}

const missing = [...names].filter((legacy) => !Array.isArray(lucide[lucideName(legacy)]));
if (missing.length) {
    console.error(`Missing Lucide mapping for ${missing.length} icons:\n${missing.map((name) => `  ${name} → ${lucideName(name)}`).join('\n')}`);
    process.exit(1);
}

const assetsDir = path.join(root, 'public/assets/icons/lucide');
fs.mkdirSync(assetsDir, { recursive: true });
const css = [
    '/* Generated by scripts/build-lucide-icons.mjs. Do not edit manually. */',
    '.bi::before,',
    ...[...names].filter((name) => name.startsWith('ph-')).sort().map((name, index, all) => `.${name}::before${index === all.length - 1 ? ' {' : ','}`),
    '    content: "";',
    '    display: inline-block;',
    '    width: 1em;',
    '    height: 1em;',
    '    vertical-align: -0.125em;',
    '    background-color: currentColor;',
    '    -webkit-mask-repeat: no-repeat;',
    '    mask-repeat: no-repeat;',
    '    -webkit-mask-position: center;',
    '    mask-position: center;',
    '    -webkit-mask-size: contain;',
    '    mask-size: contain;',
    '}',
];

function escapeXml(value) {
    return String(value).replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;');
}

for (const legacy of [...names].sort()) {
    const icon = lucide[lucideName(legacy)];
    const nodes = icon.map(([tag, attributes]) => {
        const attrs = Object.entries(attributes).map(([key, value]) => `${key}="${escapeXml(value).replaceAll('currentColor', 'black')}"`).join(' ');
        return `<${tag} ${attrs}/>`;
    }).join('');
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${nodes}</svg>`;
    fs.writeFileSync(path.join(assetsDir, `${legacy}.svg`), svg);
    css.push(`.${legacy}::before { -webkit-mask-image: url('/assets/icons/lucide/${legacy}.svg'); mask-image: url('/assets/icons/lucide/${legacy}.svg'); }`);
}
fs.writeFileSync(path.join(root, 'resources/css/lucide-icons.css'), css.join('\n') + '\n');
console.log(`Generated ${names.size} Lucide SVG icons and CSS mappings.`);
