<p class="eyebrow">Recuperación de acceso</p>
<h2>Crear contraseña nueva</h2>
<?php if (!empty($message)): ?><div class="notice notice-info" role="status"><?= e($message) ?></div><?php endif; ?>
<?php if (!empty($resetResult)): ?><div class="notice notice-info" role="status"><?= e($resetResult) ?></div><?php endif; ?>
<form method="post" action="<?= e($basePath) ?>/patient/reset" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label for="reset-code">PIN de seis dígitos</label>
    <input id="reset-code" name="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" minlength="6" maxlength="6" required>
    <label for="reset-password">Contraseña nueva</label>
    <input id="reset-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
    <label for="reset-password-confirm">Confirmar contraseña</label>
    <input id="reset-password-confirm" name="password_confirm" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
    <p class="field-hint">Mínimo 12 caracteres, con mayúscula, minúscula, número y carácter especial.</p>
    <button class="button button-primary" type="submit">Actualizar contraseña</button>
</form>
<p class="form-footnote"><a href="<?= e($basePath) ?>/patient/login">Volver al inicio de sesión</a></p>