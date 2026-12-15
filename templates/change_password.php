<p class="eyebrow">Seguridad de la cuenta</p>
<h2>Actualiza tu contraseña</h2>
<p class="lede">Tu cuenta requiere una contraseña nueva antes de continuar.</p>
<?php if (!empty($message)): ?><div class="notice notice-error" role="alert"><?= e($message) ?></div><?php endif; ?>
<form method="post" action="<?= e($basePath . (APP_PORTAL === 'staff' ? '/staff/password' : '/patient/password')) ?>" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label for="new-password">Contraseña nueva</label>
    <input id="new-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
    <label for="new-password-confirm">Confirmar contraseña</label>
    <input id="new-password-confirm" name="password_confirm" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
    <p class="field-hint">Mínimo 12 caracteres, con mayúscula, minúscula, número y carácter especial.</p>
    <button class="button button-primary" type="submit">Guardar contraseña</button>
</form>