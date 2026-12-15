<p class="eyebrow">Acceso institucional</p>
<h2>Ingreso de Médicos</h2>
<p class="lede"></p>
<?php if (!empty($message)): ?><div class="notice notice-error" role="alert"><?= e($message) ?></div><?php endif; ?>
<?php if (!empty($lockedUntilLocal)): ?>
<div class="notice notice-error" role="alert"><strong>Cuenta bloqueada.</strong> Se registraron varios intentos fallidos. Podrás volver a intentarlo el <?= e($lockedUntilLocal) ?> (hora de Panamá).</div>
<?php endif; ?>
<form method="post" action="<?= e($basePath) ?>/staff/login" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <fieldset class="form-stack login-fields"<?= !empty($lockedUntilLocal) ? ' disabled' : '' ?>>
    <label for="staff-identifier">Nombre de usuario</label>
    <input id="staff-identifier" name="identifier" value="<?= e($lockedIdentifier ?? '') ?>" autocomplete="username" maxlength="50" required>
    <label for="staff-password">Contraseña</label>
    <input id="staff-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
    <button class="button button-primary" type="submit">Continuar</button>
    </fieldset>
</form>
<?php if (!empty($lockedUntilLocal)): ?><p class="form-footnote"><a href="<?= e($basePath) ?>/staff/login">Ingresar con otra cuenta</a></p><?php endif; ?>
<p class="form-footnote">Las cuentas de personal son creadas y administradas por usuarios autorizados.</p>

<p class="form-footnote"><a href="<?= e($basePath) ?>/access">Volver a las opciones de acceso</a></p>
