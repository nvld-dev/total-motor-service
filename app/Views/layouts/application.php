<?php
declare(strict_types=1);

use App\Helpers\View;

if ($csrfToken !== null) {
    $navigationUrls += ['harga' => '/pengelolaan-harga', 'transaksi' => '/transaksi', 'transaksi-baru' => '/transaksi/baru',
        'riwayat' => '/riwayat-servis', 'pengingat' => '/pengingat-servis', 'pengeluaran' => '/pengeluaran', 'laporan' => '/laporan'];
}
?>
<a class="skip-link" href="#konten">Lewati ke konten</a>
<div class="app-shell">
    <?php View::render('partials/sidebar', compact('appName', 'navigation', 'active', 'navigationUrls', 'csrfToken')); ?>
    <div class="app-workspace">
        <?php View::render('partials/topbar', compact('title', 'compactTitle', 'notifications', 'accountName', 'csrfToken')); ?>
        <main id="konten" class="app-content" tabindex="-1">
            <?php View::render('partials/flash', ['messages' => $pageData['flash'] ?? []]); ?>
            <?php View::render($page, $pageData); ?>
        </main>
    </div>
</div>
<?php View::render('partials/mobile-navigation', compact('active', 'navigationUrls')); ?>
<?php View::render('partials/mobile-drawer', compact('appName', 'navigation', 'active', 'navigationUrls', 'csrfToken')); ?>
<?php if ($csrfToken !== null): ?>
    <form id="logout-form" method="post" action="/logout">
        <input type="hidden" name="_csrf" value="<?= View::e($csrfToken) ?>">
    </form>
    <?php View::render('components/confirmation', [
        'id' => 'logout-confirmation',
        'title' => 'Keluar dari aplikasi?',
        'message' => 'Anda perlu masuk kembali untuk membuka halaman internal.',
        'action' => ['label' => 'Keluar', 'type' => 'submit', 'form' => 'logout-form'],
    ]); ?>
<?php endif; ?>
<?php View::render('partials/module-placeholder'); ?>
<?php View::render('components/toast-region'); ?>
