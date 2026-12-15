<p class="eyebrow">Dirección del centro</p>
<h2>Solicitudes de personal</h2>
<p class="back-link"><a href="<?= e($basePath) ?>/staff/home">Volver a mi panel</a></p>
<?php if ($done): ?><p class="notice notice-info" role="status">Decisión registrada.</p><?php endif; ?>
<?php if ($errors): ?><div class="notice notice-error" role="alert"><ul>
<?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
</ul></div><?php endif; ?>
<?php if (!$requests): ?><p>No hay solicitudes en tus centros.</p><?php endif; ?>
<?php
$labels = ['CREATE'=>'Alta','EDIT'=>'Cambio de nombre','ASSIGNMENT'=>'Cambio de rol o centro'];
$statuses = ['PENDING'=>'Pendiente','APPROVED'=>'Aprobada','REJECTED'=>'Rechazada'];
?>
<?php foreach ($requests as $item): ?>
<article class="form-stack">
    <h3><?= e(($labels[$item['request_type']] ?? 'Tipo deshabilitado')) ?> · Solicitud <?= e($item['id']) ?></h3>
    <p><?= e($item['center_name']) ?> · <?= e($statuses[$item['status']]) ?></p>
    <dl>
        <dt>Solicitante</dt><dd><?= e($item['requester']) ?></dd>
        <dt>Fecha de solicitud</dt><dd><?= e(\Panasalud\ModuleService::localTime($item['requested_at'])) ?> (Panamá)</dd>
        <dt>Motivo</dt><dd><?= e($item['request_reason']) ?></dd>
        <?php if ($item['request_type'] === 'ASSIGNMENT'): ?>
        <dt>Cuenta</dt><dd><?= e($item['target_name'] ?? '') ?></dd>
        <dt>Operación</dt><dd><?= e($item['assignment_action']==='ADD' ? 'Agregar' : 'Reemplazar') ?></dd>
        <dt>Origen</dt><dd><?= e($item['origin_center'].' · '.($item['origin_role']==='DOCTOR' ? 'Médico' : 'Secretaría')) ?></dd>
        <dt>Destino</dt><dd><?= e($item['center_name'].' · '.($item['destination_role']==='DOCTOR' ? 'Médico' : 'Secretaría')) ?></dd>
        <?php if ($item['specialty_name'] !== null): ?>
        <dt>Especialidad propuesta</dt><dd><?= e($item['specialty_name']) ?></dd>
        <?php endif; ?>
        <?php elseif ($item['request_type'] === 'EDIT'): ?>
        <dt>Nombre al solicitar</dt><dd><?= e($item['previous_display_name']) ?></dd>
        <dt>Nombre propuesto</dt><dd><?= e($item['proposed_display_name']) ?></dd>
        <?php else: ?>
        <dt>Cuenta</dt><dd><?= e($item['proposed_display_name'] ?? $item['target_name'] ?? '') ?> · <?= e($item['proposed_username']) ?></dd>
        <dt>Roles solicitados</dt><dd><?= e(implode(', ',array_filter([
            (int)$item['doctor_requested'] === 1 ? 'Médico' : '',
            (int)$item['secretary_requested'] === 1 ? 'Secretaría' : '',
        ]))) ?></dd>
        <?php if ($item['specialty_name'] !== null): ?>
        <dt>Especialidad</dt><dd><?= e($item['specialty_name']) ?></dd>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($item['status'] !== 'PENDING'): ?>
        <dt>Revisó</dt><dd><?= e($item['reviewer'] ?? '') ?></dd>
        <dt>Fecha de decisión</dt><dd><?= e(\Panasalud\ModuleService::localTime($item['decided_at'])) ?> (Panamá)</dd>
        <dt>Motivo de decisión</dt><dd><?= e($item['decision_reason'] ?? '') ?></dd>
        <?php endif; ?>
    </dl>
    <?php if ($item['status'] === 'PENDING' && isset($labels[$item['request_type']]) && (int)$item['requested_by'] !== $actorId): ?>
    <form method="post" action="<?= e($basePath) ?>/staff/user-requests" class="form-stack">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="request_id" value="<?= e($item['id']) ?>">
        <label>Motivo de la decisión<input name="reason" minlength="10" maxlength="240" required></label>
        <button class="button button-primary" type="submit" name="decision" value="APPROVED">Aprobar</button>
        <button class="button button-secondary" type="submit" name="decision" value="REJECTED">Rechazar</button>
    </form>
    <?php endif; ?>
</article>
<?php endforeach; ?>
