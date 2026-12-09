<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<main class="login-page">
    <div class="login-scene" aria-hidden="true">
        <div class="login-car"><?php View::icon('car-front', 640); ?></div>
    </div>
    <div class="login-frame">
        <header class="login-header">
            <?php View::render('partials/wordmark', compact('appName')); ?>
            <?php View::render('partials/theme-toggle'); ?>
        </header>
        <section class="login-card card" aria-labelledby="login-title">
            <header class="login-card-header">
                <h1 id="login-title">Masuk</h1>
                <p>Gunakan akun administrator bengkel Anda.</p>
            </header>
            <?php if (isset($alert)): ?><?php View::render('components/alert', $alert); ?><?php endif; ?>
            <form class="login-form" method="post" action="/login" data-login-form novalidate>
                <input type="hidden" name="_csrf" value="<?= View::e($token) ?>">
                <?php View::render('components/field', [
                    'id' => 'username', 'label' => 'Username', 'icon' => 'user-round',
                    'value' => $username ?? '', 'error' => $errors['username'] ?? null,
                    'required' => true, 'autocomplete' => 'username', 'inlineValidation' => true,
                ]); ?>
                <?php View::render('components/field', [
                    'id' => 'password', 'label' => 'Kata sandi', 'type' => 'password', 'icon' => 'lock-keyhole',
                    'error' => $errors['password'] ?? null, 'autocomplete' => 'current-password',
                    'required' => true, 'passwordToggle' => true, 'inlineValidation' => true,
                ]); ?>
                <?php View::render('components/button', [
                    'type' => 'submit', 'label' => 'Masuk', 'loadingLabel' => 'Sedang masuk…',
                ]); ?>
            </form>
        </section>
    </div>
</main>
