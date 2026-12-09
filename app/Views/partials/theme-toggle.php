<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<button type="button" class="button button--icon theme-toggle" id="theme-toggle" aria-label="Tema gelap" aria-pressed="false">
    <span class="theme-light"><?php View::icon('moon', 19); ?></span>
    <span class="theme-dark"><?php View::icon('sun', 19); ?></span>
</button>
