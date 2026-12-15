<p class="eyebrow">Área institucional</p><h2>Solicitudes de cancelación</h2>
<p class="lede">Consulta las solicitudes dentro de tus asignaciones y centros autorizados.</p>
<p class="back-link"><a href="<?= e($basePath) ?>/staff/home"><svg class="icon"><use href="#i-back"/></svg>Volver a mi panel</a></p>
<?php require __DIR__.'/module_navigation.php'; ?>
<?php if ($done): ?><p class="notice notice-info" role="status">La operación se registró correctamente.</p><?php endif; ?>
<?php if (!$rows): ?><p>No hay solicitudes dentro de tu ámbito autorizado.</p><?php endif; ?>
<?php foreach ($rows as $row): ?>
<article class="center-card">
<h3>Solicitud <?= e($row['id']) ?> · Cita <?= e($row['appointment_id']) ?></h3>
<p><?= e($row['patient_name']) ?> · <?= e($row['doctor_name']) ?><br><?= e($row['center_name']) ?> · <?= e($row['start_local']) ?> (Panamá)</p>
<p><strong>Estado:</strong> <?= e($row['status']) ?><br><strong>Solicitada por:</strong> <?= e($row['requester_name']) ?><br><strong>Motivo:</strong> <?= e($row['reason']) ?></p>
<?php if ($row['review_reason']!==null): ?><p><strong>Revisión:</strong> <?= e($row['review_reason']) ?></p><?php endif; ?>
<?php if ($row['status'] === 'PENDIENTE' && $row['canReview']): ?>
<form method="post" action="<?= e($basePath) ?>/staff/cancellations" class="form-stack">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="request_id" value="<?= e($row['id']) ?>"><input type="hidden" name="appointment_id" value="<?= e($row['appointment_id']) ?>">
<label for="decision-<?= e($row['id']) ?>">Decisión</label><select id="decision-<?= e($row['id']) ?>" name="operation" required><option value="">Selecciona una decisión</option><option value="APPROVE_CANCEL">Aprobar cancelación</option><option value="REJECT_CANCEL">Rechazar solicitud</option></select>
<label for="reason-<?= e($row['id']) ?>">Motivo de la decisión</label><input id="reason-<?= e($row['id']) ?>" name="reason" minlength="10" maxlength="240" required>
<label class="check-row"><input type="checkbox" name="confirmed" value="1" required>Confirmo la decisión sobre esta solicitud.</label><button class="button button-primary" type="submit">Registrar decisión</button>
</form>
<?php endif; ?>
</article>
<?php endforeach; ?>
