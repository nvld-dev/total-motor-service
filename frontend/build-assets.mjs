import { copyFile, mkdir, readFile, writeFile } from 'node:fs/promises';

const output = new URL('../public/assets/', import.meta.url);
const dependencies = new URL('../node_modules/', import.meta.url);
const icons = [
    'arrow-down-left', 'arrow-left', 'arrow-left-right', 'arrow-up-right', 'bell', 'boxes', 'calendar-clock', 'calendar-days', 'car-front', 'chart-no-axes-column-increasing', 'check', 'clock',
    'chevron-down', 'chevron-left', 'chevron-right', 'circle-alert', 'circle-check', 'circle-dollar-sign',
    'code-xml', 'ellipsis', 'eye', 'eye-off', 'history', 'house', 'inbox', 'info', 'layout-dashboard', 'loader-circle', 'lock-keyhole',
    'lock', 'log-out', 'menu', 'message-circle', 'minus', 'moon', 'package', 'panel-left', 'pencil', 'plus', 'printer', 'receipt-text', 'refresh-cw', 'rotate-ccw',
    'search', 'sun', 'tags', 'trash-2', 'triangle-alert', 'user-round', 'users', 'wallet', 'warehouse',
    'wrench', 'x', 'zap', 'shopping-cart', 'package-plus', 'package-minus', 'bell-ring',
];

const fonts = new URL('fonts/', output);
const iconFolder = new URL('icons/', output);
const charts = new URL('vendor/chart.js/', output);
await Promise.all([fonts, iconFolder, charts].map((folder) => mkdir(folder, { recursive: true })));
await Promise.all([400, 500, 600, 700].map((weight) => {
    const filename = `poppins-latin-${weight}-normal.woff2`;
    return copyFile(new URL('@fontsource/poppins/files/' + filename, dependencies), new URL(filename, fonts));
}));

const pathsByIcon = new Map(await Promise.all(icons.map(async (icon) => {
    const svg = await readFile(new URL(`lucide-static/icons/${icon}.svg`, dependencies), 'utf8');
    const paths = svg.slice(svg.indexOf('>', svg.indexOf('<svg')) + 1, svg.lastIndexOf('</svg>')).trim();
    return [icon, paths.replace(/\r?\n\s*/g, '')];
})));
const symbols = [...pathsByIcon].map(([icon, paths]) => `  <symbol id="${icon}" viewBox="0 0 24 24">${paths}</symbol>`);
const favicon = [
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">',
    '  <rect width="32" height="32" rx="7" fill="#c2410c"/>',
    '  <g transform="translate(4 4)" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">',
    '    ' + pathsByIcon.get('wrench'),
    '  </g>',
    '</svg>',
].join('\n') + '\n';
const chartSource = await readFile(new URL('chart.js/dist/chart.umd.min.js', dependencies), 'utf8');
await Promise.all([
    writeFile(new URL('lucide.svg', iconFolder), '<svg xmlns="http://www.w3.org/2000/svg">\n' + symbols.join('\n') + '\n</svg>\n'),
    writeFile(new URL('favicon.svg', iconFolder), favicon),
    copyFile(new URL('lucide-static/LICENSE', dependencies), new URL('LICENSE-lucide.txt', iconFolder)),
    copyFile(new URL('@fontsource/poppins/LICENSE', dependencies), new URL('LICENSE-poppins.txt', fonts)),
    writeFile(new URL('chart.umd.min.js', charts), chartSource.replace(/\r?\n\/\/# sourceMappingURL=[^\r\n]*/, '')),
    copyFile(new URL('chart.js/LICENSE.md', dependencies), new URL('LICENSE.md', charts)),
    copyFile(new URL('@kurkle/color/LICENSE.md', dependencies), new URL('LICENSE-kurkle-color.md', charts)),
]);
