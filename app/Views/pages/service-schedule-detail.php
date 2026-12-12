<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<section class="card transaction-panel" aria-labelledby="service-schedule-title">
    <h2 id="service-schedule-title">Jadwal Servis Berikutnya</h2>
    <?php if ($schedule === null): ?>
        <p class="caption">Transaksi servis ini tidak memiliki jadwal.</p>
    <?php else: ?>
        <dl class="transaction-facts">
            <div><dt>Interval servis</dt><dd><?= View::e($schedule['interval_bulan']) ?> bulan</dd></div>
            <div><dt>Tanggal servis berikutnya</dt><dd><?= View::e(date('d/m/Y', strtotime($schedule['tanggal_servis_berikutnya']))) ?></dd></div>
            <div><dt>Status jadwal</dt><dd><?php View::render('components/badge', ['status' => $schedule['status']]); ?></dd></div>
        </dl>
        <?php if (!empty($showReminderHistory)): ?>
            <?php View::render('components/button', [
                'label' => 'Riwayat Pengingat', 'href' => '/pengingat-servis?riwayat=' . $schedule['id_jadwal'],
                'icon' => 'history', 'variant' => 'secondary',
            ]); ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
