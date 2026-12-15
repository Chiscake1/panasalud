<p class="eyebrow">Portal de pacientes</p>
<h2>Crear cuenta de paciente</h2>
<p class="lede">Validaremos tus datos contra el padrón y verificaremos tu correo.</p>
<?php if (!empty($errors)): ?><div class="notice notice-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php $values = $values ?? []; ?>
<p class="field-hint">Si ya tienes una cuenta de personal sin rol de paciente, utiliza su mismo correo y contraseña actual. Primero completa cualquier cambio inicial pendiente desde el acceso de personal. Tras validar el PIN se añadirá PATIENT a esa misma cuenta, sin cambiar sus roles laborales ni su contraseña.</p>
<form method="post" action="<?= e($basePath) ?>/patient/register" class="form-stack">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<label for="first-names">Nombres</label><input id="first-names" name="first_names" value="<?= e($values['first_names'] ?? '') ?>" autocomplete="given-name" maxlength="60" required>
<label for="last-names">Apellidos</label><input id="last-names" name="last_names" value="<?= e($values['last_names'] ?? '') ?>" autocomplete="family-name" maxlength="60" required>
<label for="document-type">Tipo de documento</label><select id="document-type" name="document_type" required><option value="CEDULA" <?= ($values['document_type'] ?? 'CEDULA') === 'CEDULA' ? 'selected' : '' ?>>Cédula</option><option value="PASAPORTE" <?= ($values['document_type'] ?? '') === 'PASAPORTE' ? 'selected' : '' ?>>Pasaporte</option></select>
<label for="country">País emisor del pasaporte</label><input id="country" name="issuing_country" value="<?= e($values['issuing_country'] ?? 'PA') ?>" minlength="2" maxlength="2" pattern="[A-Za-z]{2}" required><p class="field-hint">Código de dos letras. Para la cédula panameña se utiliza PA.</p>
<label for="document-number">Número de documento</label><input id="document-number" name="document_number" value="<?= e($values['document_number'] ?? '') ?>" autocomplete="off" maxlength="40" required><p class="field-hint">Escribe tu documento exactamente como figura en el padrón. Para las cédulas, conserva los guiones.</p>
<label for="birth-date">Fecha de nacimiento</label><input id="birth-date" name="birth_date" type="date" value="<?= e($values['birth_date'] ?? '') ?>" autocomplete="bday" required>
<label for="register-email">Correo electrónico</label><input id="register-email" name="email" type="email" value="<?= e($values['email'] ?? '') ?>" autocomplete="email" maxlength="254" required>
<label for="email-confirm">Confirmar correo electrónico</label><input id="email-confirm" name="email_confirm" type="email" value="<?= e($values['email_confirm'] ?? '') ?>" autocomplete="email" maxlength="254" required>
<label for="phone">Teléfono (opcional)</label><input id="phone" name="phone" type="tel" value="<?= e($values['phone'] ?? '') ?>" autocomplete="tel" maxlength="25">
<label for="register-password">Contraseña</label><input id="register-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
<p class="field-hint">Mínimo 12 caracteres, con mayúscula, minúscula, número y símbolo. Utiliza una contraseña exclusiva para PanaSalud.</p>
<label for="password-confirm">Confirmar contraseña</label><input id="password-confirm" name="password_confirm" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
<button class="button button-primary" type="submit">Validar identidad y crear cuenta</button>
</form>
<p class="form-footnote">Tus datos se utilizan únicamente para comprobar tu identidad como paciente.</p>
<p class="form-footnote">¿Ya tienes cuenta? <a href="<?= e($basePath) ?>/patient/login">Iniciar sesión</a></p>
