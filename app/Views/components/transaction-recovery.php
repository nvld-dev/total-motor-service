<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<section class="card transaction-recovery" data-transaction-recovery data-account="<?= View::e($accountId) ?>" hidden>
    <h2 data-recovery-title>Hasil operasi belum diketahui</h2>
    <p data-recovery-message role="status"></p>
    <div class="transaction-actions">
        <button class="button button--secondary" type="button" data-recovery-check>Periksa Hasil</button>
        <button class="button button--primary" type="button" data-recovery-retry>Coba Lagi dengan Kunci Sama</button>
        <a class="button button--secondary" data-recovery-origin hidden>Kembali ke Formulir</a>
    </div>
</section>
