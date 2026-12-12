<?php
declare(strict_types=1);

use App\Helpers\View;

$format = static fn (int $number): string => number_format($number, 0, ',', '.');
?>
<div class="customer-detail">
    <section>
        <h3>Informasi Kendaraan</h3>
        <dl class="customer-detail-values">
            <?php foreach ([
                'Nomor Polisi' => $vehicle['no_polisi'], 'Merek' => $vehicle['merek'], 'Model' => $vehicle['model'],
                'Tahun' => (int) $vehicle['tahun'] > 0 ? $vehicle['tahun'] : '—',
            ] as $label => $value): ?>
                <div><dt><?= View::e($label) ?></dt><dd><?= View::e($value) ?></dd></div>
            <?php endforeach; ?>
            <div>
                <dt>Status kendaraan</dt>
                <dd><?php View::render('components/badge', ['status' => $vehicle['is_active'] ? 'aktif' : 'nonaktif']); ?></dd>
            </div>
        </dl>
    </section>
    <section>
        <h3>Pemilik Saat Ini</h3>
        <dl class="customer-detail-values">
            <div><dt>Nama</dt><dd><?= View::e($vehicle['owner_name']) ?></dd></div>
            <div><dt>Nomor WhatsApp</dt><dd><?= View::e($vehicle['owner_phone']) ?></dd></div>
            <div>
                <dt>Status pemilik</dt>
                <dd><?php View::render('components/badge', ['status' => $vehicle['owner_active'] ? 'aktif' : 'nonaktif']); ?></dd>
            </div>
        </dl>
    </section>
    <section>
        <h3>Riwayat dan Jadwal Servis</h3>
        <dl class="customer-detail-values">
            <div><dt>Jumlah transaksi</dt><dd><?= $format((int) $vehicle['history']['transactions']) ?></dd></div>
            <div><dt>Servis selesai</dt><dd><?= $format((int) $vehicle['history']['completed_services']) ?></dd></div>
        </dl>
        <?php View::render('components/button', [
            'label' => 'Lihat Riwayat Servis', 'variant' => 'secondary', 'icon' => 'history',
            'href' => '/riwayat-servis?id_kendaraan=' . $vehicle['id_kendaraan'],
        ]); ?>
        <?php if ($vehicle['can_delete']): ?>
            <p class="vehicle-note">Belum ada riwayat transaksi.</p>
        <?php else: ?>
            <p class="vehicle-note"><?= View::e($vehicle['delete_reason']) ?></p>
        <?php endif; ?>
        <?php if ($vehicle['schedules'] === []): ?>
            <p class="vehicle-note">Belum ada jadwal servis aktif.</p>
        <?php else: ?>
            <dl class="customer-detail-values vehicle-note">
                <?php foreach ($vehicle['schedules'] as $schedule): ?>
                    <?php $date = new DateTimeImmutable($schedule['tanggal_servis_berikutnya']); ?>
                    <div><dt>Jadwal servis aktif</dt><dd><time datetime="<?= View::e($date->format('Y-m-d')) ?>"><?= View::e($date->format('d/m/Y')) ?></time></dd></div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </section>
</div>
