<p class="eyebrow">Portal de pacientes</p>
<h2>Iniciar sesión</h2>
<p class="lede">Ingresa con tu correo y contraseña.</p>
<?php if (!empty($message)): ?><div class="notice notice-error" role="alert"><?= e($message) ?></div><?php endif; ?>
<?php if (!empty($lockedUntilLocal)): ?>
<div class="notice notice-error" role="alert"><strong>Cuenta bloqueada.</strong> Se registraron varios intentos fallidos. Podrás volver a intentarlo el <?= e($lockedUntilLocal) ?> (hora de Panamá).</div>
<?php endif; ?>
<form method="post" action="<?= e($basePath) ?>/patient/login" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <fieldset class="form-stack login-fields"<?= !empty($lockedUntilLocal) ? ' disabled' : '' ?>>
    <label for="patient-email">Correo electrónico</label>
    <input id="patient-email" name="email" type="email" value="<?= e($lockedIdentifier ?? '') ?>" autocomplete="username" maxlength="254" required>
    <label for="patient-password">Contraseña</label>
    <input id="patient-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
    <button class="button button-primary" type="submit">Continuar</button>
    </fieldset>
</form>
<div class="form-links">
    <?php if (!empty($lockedUntilLocal)): ?><a href="<?= e($basePath) ?>/patient/login">Ingresar con otra cuenta</a><?php endif; ?>
    <a href="<?= e($basePath) ?>/patient/forgot">Olvidé mi contraseña</a>
    <span>¿Primera vez? <a href="<?= e($basePath) ?>/patient/register">Crear cuenta</a></span>
</div>
