<p class="eyebrow">Administración de aplicación</p>
<h2>Usuarios y roles</h2>
<p class="lede">Solicita altas de personal y cambios de nombre visible. Dirección revisa cada solicitud antes de que se aplique.</p>
<p class="back-link"><a href="<?= e($basePath) ?>/staff/home"><svg class="icon"><use href="#i-back"/></svg>Volver a mi panel</a></p>
<?php if ($requested): ?><div class="notice notice-info" role="status">Solicitud pendiente de revisión por Dirección.</div><?php endif; ?>
<?php if (!empty($unlocked)): ?><div class="notice notice-info" role="status">Desbloqueo aplicado. Las sesiones y los PIN anteriores quedaron invalidados; solicita un PIN nuevo. El límite por IP sigue vigente.</div><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" action="<?= e($basePath) ?>/staff/users" class="form-stack">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<div class="admin-grid"><section class="form-stack">
<label for="username">Nombre de usuario</label><input id="username" name="username" minlength="3" maxlength="50" autocomplete="off" required>
<label for="first-names">Nombres según el padrón</label><input id="first-names" name="first_names" maxlength="60" required>
<label for="last-names">Apellidos según el padrón</label><input id="last-names" name="last_names" maxlength="60" required>
<label for="document-type">Tipo de documento</label><select id="document-type" name="document_type"><option value="CEDULA">Cédula</option><option value="PASAPORTE">Pasaporte</option></select>
<label for="country">País emisor del pasaporte</label><input id="country" name="issuing_country" value="PA" maxlength="2" required>
<label for="document-number">Cédula o pasaporte</label><input id="document-number" name="document_number" maxlength="40" required>
<label for="birth-date">Fecha de nacimiento del padrón</label><input id="birth-date" name="birth_date" type="date" required>
<label for="email">Correo para recibir los PIN</label><input id="email" name="email" type="email" maxlength="254" required>
<label for="password">Contraseña inicial</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
<label for="confirmation">Confirmar contraseña inicial</label><input id="confirmation" name="password_confirm" type="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
<p class="field-hint">Usa al menos 12 caracteres, con mayúscula, minúscula, número y símbolo.</p>
</section><section class="form-stack">
<fieldset><legend>Roles del personal (uno o varios)</legend>
<?php foreach (['DOCTOR'=>'Médico','SECRETARY'=>'Secretaría'] as $code=>$label): ?>
<label class="role-check"><input type="checkbox" name="roles[]" value="<?= e($code) ?>"> <?= e($label) ?></label>
<?php endforeach; ?></fieldset>
<label for="center">Centro de los roles asistenciales</label><select id="center" name="center_id"><option value="">Seleccionar centro</option><?php foreach ($centers as $center): ?><option value="<?= e($center['id']) ?>"><?= e($center['name']) ?></option><?php endforeach; ?></select>
<p class="field-hint">Selecciona el centro que revisará la solicitud.</p>
<label for="license">Licencia médica (si es médico)</label><input id="license" name="license_code" maxlength="40">
<label for="specialty">Especialidad (si es médico)</label><select id="specialty" name="specialty_id"><option value="">Seleccionar especialidad</option><?php foreach ($specialties as $specialty): ?><option value="<?= e($specialty['id']) ?>"><?= e($specialty['name']) ?></option><?php endforeach; ?></select>
</section></div>
<label for="request-reason">Motivo de la solicitud</label><input id="request-reason" name="reason" minlength="10" maxlength="240" required>
<button class="button button-primary" type="submit">Solicitar alta de personal</button>
</form>
<h3>Solicitar cambio de nombre visible</h3>
<form method="post" action="<?= e($basePath) ?>/staff/users" class="form-stack">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<input type="hidden" name="action" value="edit_name">
<label for="edit-user">Cuenta</label>
<select id="edit-user" name="user_id" required><option value="">Seleccionar cuenta</option>
<?php foreach ($users as $entry): ?>
<?php if ((int)$entry['id']!==$actorId && (int)$entry['active']===1): ?>
<option value="<?= e($entry['id']) ?>"><?= e($entry['display_name'].' · '.$entry['usuario']) ?></option>
<?php endif; ?>
<?php endforeach; ?>
</select>
<label for="edit-center">Centro</label>
<select id="edit-center" name="center_id" required><option value="">Seleccionar centro</option>
<?php foreach ($centers as $center): ?><option value="<?= e($center['id']) ?>"><?= e($center['name']) ?></option><?php endforeach; ?>
</select>
<label for="edit-display-name">Nombre visible propuesto</label>
<input id="edit-display-name" name="display_name" maxlength="120" required>
<label for="edit-reason">Motivo de la edición</label>
<input id="edit-reason" name="reason" minlength="10" maxlength="240" required>
<button class="button button-primary" type="submit">Solicitar cambio</button>
</form>
<h3>Solicitar cambio de rol o centro</h3>
<?php if (!$assignmentSources): ?>
<p>No hay asignaciones de personal disponibles en los centros que administras.</p>
<?php else: ?>
<form method="post" action="<?= e($basePath) ?>/staff/users" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="action" value="assignment">
    <label for="assignment-origin">Cuenta y asignación de origen</label>
    <select id="assignment-origin" name="origin" required>
        <option value="">Seleccionar asignación</option>
        <?php foreach ($assignmentSources as $entry): ?>
        <option value="<?= e($entry['id'].':'.$entry['center_id'].':'.$entry['role']) ?>"><?= e($entry['display_name'].' · '.$entry['usuario'].' · '.$entry['center_name'].' · '.($entry['role']==='DOCTOR' ? 'Médico' : 'Secretaría')) ?></option>
        <?php endforeach; ?>
    </select>
    <label for="assignment-action">Operación</label>
    <select id="assignment-action" name="assignment_action" required>
        <option value="ADD">Agregar asignación y conservar la de origen</option>
        <option value="REPLACE">Reemplazar la asignación de origen</option>
    </select>
    <label for="assignment-center">Centro de destino</label>
    <select id="assignment-center" name="destination_center" required>
        <option value="">Seleccionar centro</option>
        <?php foreach ($assignmentCenters as $center): ?><option value="<?= e($center['id']) ?>"><?= e($center['name']) ?></option><?php endforeach; ?>
    </select>
    <label for="assignment-role">Rol de destino</label>
    <select id="assignment-role" name="destination_role" required>
        <option value="">Seleccionar rol</option>
        <option value="DOCTOR">Médico</option><option value="SECRETARY">Secretaría</option>
    </select>
    <p class="field-hint">Para un nuevo perfil médico, indica licencia y especialidad. Un perfil médico existente puede conservar sus datos.</p>
    <label for="assignment-license">Licencia profesional</label>
    <input id="assignment-license" name="assignment_license" maxlength="40">
    <label for="assignment-specialty">Especialidad</label>
    <select id="assignment-specialty" name="assignment_specialty">
        <option value="">Seleccionar especialidad</option>
        <?php foreach ($specialties as $specialty): ?><option value="<?= e($specialty['id']) ?>"><?= e($specialty['name']) ?></option><?php endforeach; ?>
    </select>
    <label for="assignment-reason">Motivo</label>
    <input id="assignment-reason" name="reason" minlength="10" maxlength="240" required>
    <button class="button button-primary" type="submit">Enviar a Dirección de destino</button>
</form>
<?php endif; ?>

<h3>Inventario de cuentas</h3><div class="table-scroll"><table><thead><tr><th>Usuario</th><th>Nombre</th><th>Roles</th><th>Activa</th><th>Cambio inicial pendiente</th><th>Fallos de contraseña</th><th>Bloqueo temporal</th><th>Desbloqueo</th></tr></thead><tbody>
<?php foreach ($users as $entry): ?><tr><td><?= e($entry['usuario']) ?></td><td><?= e($entry['display_name']) ?></td><td><?= e($entry['roles']??'') ?></td><td><?= (int)$entry['active']===1?'Sí':'No' ?></td><td><?= (int)$entry['must_change_password']===1?'Sí':'No' ?></td>
<td><?= e((int)$entry['failed_login_attempts']) ?></td><td><?php if (!empty($entry['locked_until'])): ?><?= !empty($entry['login_locked'])?'Bloqueada hasta ':'Bloqueo vencido: ' ?><?= e((new \DateTimeImmutable($entry['locked_until'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Panama'))->format('d/m/Y H:i')) ?> (Panamá)<?php else: ?>Sin bloqueo<?php endif; ?></td>
<td><?php if ((int)$entry['id']!==(int)$actorId && (int)$entry['active']===1 && ((int)$entry['failed_login_attempts']>0 || $entry['locked_until']!==null)): ?>
<form method="post" action="<?= e($basePath) ?>/staff/users" class="form-stack">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="unlock"><input type="hidden" name="user_id" value="<?= e((int)$entry['id']) ?>">
<label>Motivo para <?= e($entry['display_name']) ?><input name="reason" minlength="10" maxlength="160" autocomplete="off" required></label>
<label><input type="checkbox" name="confirm" value="1" required> Confirmo el desbloqueo de esta cuenta</label>
<button class="button button-secondary" type="submit">Desbloquear cuenta</button></form>
<?php else: ?>No corresponde<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>

<p class="form-footnote">El personal ingresa por nombre de usuario. Varias cuentas de personal pueden compartir correo; un correo asociado al rol PATIENT es exclusivo y no puede reutilizarse.</p>
