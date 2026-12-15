<p class="eyebrow">Recuperación de acceso</p>
<h2>Restablecer contraseña</h2>
<p class="lede">Te enviaremos un PIN al correo asociado a tu cuenta de paciente.</p>
<form method="post" action="<?= e($basePath) ?>/patient/forgot" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label for="recovery-email">Correo electrónico</label>
    <input id="recovery-email" name="email" type="email" autocomplete="email" maxlength="254" required>
    <button class="button button-primary" type="submit">Solicitar PIN</button>
</form>
<p class="form-footnote"><a href="<?= e($basePath) ?>/patient/login">Volver al inicio de sesión</a></p>