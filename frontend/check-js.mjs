import { spawnSync } from 'node:child_process';
import { globSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const cwd = fileURLToPath(new URL('../', import.meta.url));
const files = globSync([
    'frontend/**/*.mjs',
    'public/assets/js/**/*.js',
    'tests/**/*.mjs',
], { cwd }).sort();

for (const file of files) {
    const result = spawnSync(process.execPath, ['--check', file], { cwd, stdio: 'inherit', windowsHide: true });
    if (result.error) throw result.error;
    if (result.status !== 0) process.exit(result.status ?? 1);
}
console.log(`${files.length} berkas JavaScript lulus pemeriksaan sintaks.`);
