<p class="eyebrow">Verificación de seguridad</p>
<h2>Confirma tu correo</h2>
<p class="lede">Ingresa el PIN de seis dígitos enviado a tu correo. El código vence en 10 minutos.</p>
<?php if (!empty($message)): ?><div class="notice notice-error" role="alert"><?= e($message) ?></div><?php endif; ?>
<form method="post" action="<?= e($basePath . verify_path()) ?>" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label for="verification-code">PIN de seguridad</label>
    <input id="verification-code" name="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" minlength="6" maxlength="6" required>
    <button class="button button-primary" type="submit">Verificar y continuar</button>
</form>
<?php if (($purpose ?? '') === 'EMAIL_VERIFY'): ?>
    <form method="post" action="<?= e($basePath) ?>/patient/resend" class="secondary-form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <label for="resend-email">¿No llegó? Solicitar otro código</label>
        <div class="inline-fields"><input id="resend-email" name="email" type="email" autocomplete="email" required><button class="button button-secondary" type="submit" aria-label="Solicitar otro código">Enviar</button></div>
    </form>
<?php endif; ?><?php if (($purpose ?? '') !== 'EMAIL_VERIFY'): ?>
<p class="form-footnote"><a href="<?= e($basePath . login_path()) ?>">Volver al acceso y solicitar otro PIN</a></p>
<?php endif; ?>
