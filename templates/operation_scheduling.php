<p class="eyebrow">Administración del centro</p><h2>Gestionar agendas y cupos</h2>
<p class="lede">Crea horarios para médicos habilitados y administra los cupos futuros. Las fechas y horas se introducen en horario de Panamá.</p>
<p class="back-link"><a href="<?= e($basePath) ?>/staff/home"><svg class="icon"><use href="#i-back"/></svg>Volver a mi panel</a></p>
<?php require __DIR__.'/module_navigation.php'; ?>
<?php if ($done): ?><p class="notice notice-info" role="status">La operación se registró correctamente.</p><?php endif; ?>
<?php if ($canCreate): ?>
<h3>Crear un periodo de atención</h3><p>Se reutiliza la agenda del médico, centro y especialidad o se crea cuando no existe. Cada periodo dura hasta 8 horas y se divide en cupos iguales, sin solapamientos.</p>
<form method="post" action="<?= e($basePath) ?>/staff/scheduling" class="form-stack">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="operation" value="CREATE">
<label for="context">Médico · especialidad · centro</label><select id="context" name="context" required><option value="">Selecciona una asignación habilitada</option><?php foreach ($contexts as $context): ?><option value="<?= e($context['doctor_id'].':'.$context['specialty_id'].':'.$context['center_id']) ?>"><?= e($context['display_name'].' · '.$context['specialty_name'].' · '.$context['center_name']) ?></option><?php endforeach; ?></select>
<label for="period-start">Inicio (Panamá)</label><input id="period-start" type="datetime-local" name="starts_at" required>
<label for="period-end">Fin (Panamá)</label><input id="period-end" type="datetime-local" name="ends_at" required>
<label for="minutes">Duración de cada cita</label><select id="minutes" name="minutes" required><?php foreach ([10,15,20,30,60] as $minutes): ?><option value="<?= e($minutes) ?>"<?= $minutes===20?' selected':'' ?>><?= e($minutes) ?> minutos</option><?php endforeach; ?></select>
<label for="schedule-reason">Motivo</label><input id="schedule-reason" name="reason" minlength="10" maxlength="120" required><button class="button button-primary" type="submit">Crear agenda y cupos</button>
</form>
<?php endif; ?>
<h3>Cupos futuros</h3><div class="table-scroll"><table><thead><tr><th>Cupo</th><th>Médico / centro</th><th>Horario (Panamá)</th><th>Estado</th><th>Operación</th></tr></thead><tbody>
<?php foreach ($slots as $slot): ?><tr><td><?= e($slot['id']) ?></td><td><?= e($slot['doctor_name']) ?><br><?= e($slot['center_name'].' · '.$slot['specialty_name']) ?></td><td><?= e(\Panasalud\ModuleService::localTime($slot['starts_at'])) ?><br><?= e(\Panasalud\ModuleService::localTime($slot['ends_at'])) ?></td><td><?= $slot['appointment_id']!==null?'OCUPADO':e($slot['state']) ?></td><td>
<?php if ($canEnable && $slot['appointment_id']===null): ?>
<form method="post" action="<?= e($basePath) ?>/staff/scheduling" class="form-stack"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="slot_id" value="<?= e($slot['id']) ?>"><input type="hidden" name="operation" value="<?= $slot['state']==='ENABLED'?'BLOCK':'ENABLE' ?>"><label for="slot-reason-<?= e($slot['id']) ?>">Motivo</label><input id="slot-reason-<?= e($slot['id']) ?>" name="reason" minlength="10" maxlength="120" required><button type="submit" class="button button-secondary"><?= $slot['state']==='ENABLED'?'Bloquear':'Habilitar' ?></button></form>
<?php else: ?>—<?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div>
<?php if (!$slots): ?><p>No hay cupos futuros.</p><?php endif; ?>
