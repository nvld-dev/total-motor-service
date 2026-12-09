<?php
declare(strict_types=1);

use App\Helpers\View;

ob_start();
?>
<p id="module-description">Modul ini belum tersedia. Anda masih berada di halaman demonstrasi komponen.</p>
<?php
View::render('components/dialog', [
    'id' => 'module-placeholder',
    'title' => 'Modul',
    'dynamicTitle' => true,
    'descriptionId' => 'module-description',
    'body' => ob_get_clean(),
]);
