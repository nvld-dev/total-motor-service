import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';

export async function phase13Benchmark({ base, client, login, php, root, tag, token }) {
    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const csrf = token(await agent.request('/dashboard'));
    const get = (route) => () => agent.request(route, { headers: { Accept: 'application/json' } });
    const post = (route, fields) => () => agent.request(route, {
        method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(fields),
    });
    const child = spawn(php, ['tests/phase13-2-benchmark.php', tag], {
        cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true, stdio: ['pipe', 'pipe', 'inherit'],
    });
    const closed = once(child, 'close');
    const lines = createInterface({ input: child.stdout });
    let tiers = 0;
    try {
        for await (const line of lines) {
            assert.ok(line.startsWith('READY '), 'Output fixture benchmark tidak dikenali.');
            const data = JSON.parse(line.slice(6));
            const long = { awal: '2025-01-01', akhir: '2026-01-01' };
            const search = { q: 'Dummy', page: 2 };
            const cases = {
                dashboard_harian: get('/api/dashboard?periode=kustom&awal=2024-02-01&akhir=2024-02-29'),
                dashboard_bulanan: get('/api/dashboard?periode=kustom&' + new URLSearchParams(long)),
                laporan_panjang: get('/api/laporan?' + new URLSearchParams(long)),
                pelanggan_cari: post('/pelanggan/cari', { ...search, status: 'aktif' }),
                kendaraan_cari: post('/kendaraan/cari', search),
                suku_cadang_cari: post('/suku-cadang/cari', search),
                jasa_cari: post('/jasa-servis/cari', search),
                transaksi_selesai: post('/transaksi/cari', { status_transaksi: 'selesai', page: 2 }),
                transaksi_proses: post('/transaksi/cari', { status_transaksi: 'proses', q: 'Dummy laporan' }),
                batch_cari: post('/persediaan/batch/cari', search),
                fifo_detail: get('/persediaan/batch?id=' + data.batch),
                riwayat_servis: post('/riwayat-servis/cari', search),
                pengingat_servis: get('/api/pengingat-servis?page=2'),
                pengeluaran: post('/pengeluaran/cari', { ...search, kategori: 'Kapasitas', ...long }),
            };
            const http = {};
            for (const [name, read] of Object.entries(cases)) {
                const samples = [];
                for (let index = 0; index < data.warmup + data.samples; index++) {
                    const start = performance.now();
                    const response = await read();
                    const elapsed = performance.now() - start;
                    assert.equal(response.status, 200, name);
                    assert.match(response.headers.get('content-type'), /^application\/json/);
                    if (index < data.warmup) {
                        const document = JSON.parse(response.body);
                        if (name === 'pengingat_servis') assert.equal(document.page, 2);
                    } else {
                        samples.push(elapsed);
                    }
                }
                samples.sort((left, right) => left - right);
                const middle = Math.floor(data.samples / 2);
                http[name] = {
                    median_ms: Number(((samples[middle - 1] + samples[middle]) / 2).toFixed(3)),
                    p95_ms: Number(samples[Math.ceil(0.95 * data.samples) - 1].toFixed(3)),
                };
            }
            console.log('[PERF] ' + JSON.stringify({ ...data, http, node: process.version }));
            tiers++;
            child.stdin.write('continue\n');
        }
    } finally {
        child.stdin.end();
        const [exit] = await closed;
        assert.equal(exit, 0, 'Benchmark PHP gagal atau cleanup checksum tidak cocok.');
    }
    assert.equal(tiers, 2);
    console.log('[PASS] Dua volume fixture, query plan, HTTP, pagination dan checksum 16 tabel');
}
