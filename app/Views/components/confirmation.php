<?php
declare(strict_types=1);

use App\Helpers\View;

ob_start();
?>
<p id="<?= View::e($id) ?>-description" data-confirm-message><?= View::e($message) ?></p>
<?= $extra ?? '' ?>
<?php
View::render('components/dialog', [
    'id' => $id,
    'title' => $title,
    'descriptionId' => $id . '-description',
    'body' => ob_get_clean(),
    'action' => $action + ['variant' => 'danger'],
]);
