<p class="eyebrow"><?= APP_PORTAL==='patient'?'Portal de pacientes':'Área institucional' ?></p>
<h2><?= e($title) ?></h2>
<p class="back-link"><a href="<?= e($basePath.'/'.APP_PORTAL.'/appointments?id='.(int)$appointment['id']) ?>"><svg class="icon"><use href="#i-back"/></svg>Volver a la cita</a></p>
<?php require __DIR__.'/module_navigation.php'; ?>
<div class="notice notice-info"><strong>Cita <?= e($appointment['id']) ?></strong><br>
<?= e($appointment['patient_name']) ?> · <?= e($appointment['doctor_name']) ?><br>
<?= e($appointment['center_name']) ?> · <?= e($appointment['specialty_name']) ?><br>
<?= e($appointment['start_local']) ?> — <?= e($appointment['end_local']) ?> (Panamá)</div>
<?php if ($operation==='REQUEST_CANCEL'): ?><p>La cita seguirá confirmada hasta que el director del centro apruebe la solicitud.</p><?php endif; ?>
<?php if ($operation==='RESCHEDULE'): ?><p>Elige un cupo de la misma agenda. El horario anterior se libera únicamente si la nueva reserva se confirma. La cita anterior y su historial se conservan.</p><?php endif; ?>
<?php if ($operation==='RESCHEDULE' && !$targets): ?><p class="notice notice-info">No hay otros cupos disponibles en esta agenda. Consulta de nuevo más adelante.</p>
<?php else: ?>
<form method="post" action="<?= e($basePath.'/'.APP_PORTAL.'/appointment-action') ?>" class="form-stack">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= e($appointment['id']) ?>"><input type="hidden" name="operation" value="<?= e($operation) ?>">
<?php if ($operation==='RESCHEDULE'): ?><label for="target-slot">Nuevo horario</label><select name="target_slot" id="target-slot" required><option value="">Selecciona un cupo</option><?php foreach ($targets as $target): ?><option value="<?= e($target['id']) ?>"><?= e($target['label']) ?></option><?php endforeach; ?></select><?php endif; ?>
<label for="operation-reason">Motivo de la operación</label><input id="operation-reason" name="reason" minlength="10" maxlength="240" required>
<label class="check-row"><input type="checkbox" name="confirmed" value="1" required>Revisé la cita y confirmo esta operación.</label>
<button type="submit" class="button button-primary"><?= e($title) ?></button>
</form>
<?php endif; ?>
