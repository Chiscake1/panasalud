<p class="eyebrow"><?= APP_PORTAL === 'patient' ? 'Área personal' : 'Área institucional' ?></p>
<h2><?= e($title) ?></h2>
<p class="lede"><?= e($description) ?></p>
<p class="back-link"><a href="<?= e($basePath . '/' . APP_PORTAL . '/home') ?>"><svg class="icon"><use href="#i-back"/></svg>Volver a mi panel</a></p>
<?php require __DIR__.'/module_navigation.php'; ?>
<?php if ($rows === []): ?>
<p class="notice notice-info">No hay registros disponibles dentro de tu ámbito autorizado.</p>
<?php else: ?>
<div class="table-scroll"><table>
<thead><tr><?php foreach ($columns as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?>
<?php if (!empty($detailPath) && !$isDetail): ?><th scope="col">Consulta</th><?php endif; ?></tr></thead>
<tbody><?php foreach ($rows as $row): ?><tr>
<?php foreach ($columns as $key=>$label): $cell = isset($row[$key]) ? (string)$row[$key] : '—'; ?><td data-label="<?= e($label) ?>"><?php if (in_array($key, ['status','availability','result'], true) && $cell !== '—'): ?><span class="badge badge-<?= e(strtolower(preg_replace('/[^A-Za-z]/', '', $cell))) ?>"><?= e($cell) ?></span><?php else: ?><?= e($cell) ?><?php endif; ?></td><?php endforeach; ?>
<?php if (!empty($detailPath) && !$isDetail): ?><td data-label="Consulta"><a href="<?= e($basePath.$detailPath.'?id='.(int)$row['id']) ?>">Ver detalle</a></td><?php endif; ?>
</tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php if (!empty($usesTime)): ?><p class="form-footnote">Fechas y horas de Panamá.</p><?php endif; ?>
<?php if (!empty($relatedAppointments)): ?>
<p>Reprogramaciones:</p><ul><?php foreach ($relatedAppointments as $relation): ?><li><a href="<?= e($basePath.'/'.APP_PORTAL.'/appointments?id='.(int)$relation['original_id']) ?>">Cita anterior <?= e($relation['original_id']) ?></a> → <a href="<?= e($basePath.'/'.APP_PORTAL.'/appointments?id='.(int)$relation['replacement_id']) ?>">Nueva cita <?= e($relation['replacement_id']) ?></a></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if (!empty($appointmentActions)): ?>
<div class="action-links"><?php foreach ($appointmentActions as $action): ?><a class="button button-secondary" href="<?= e($basePath.$action['path']) ?>"><?= e($action['label']) ?></a><?php endforeach; ?></div>
<?php endif; ?>
<?php if (!empty($appointmentHistory)): ?>
<h3>Historial de la cita</h3><div class="table-scroll"><table><thead><tr><th>Fecha</th><th>Estado anterior</th><th>Estado nuevo</th><th>Responsable</th><th>Motivo</th></tr></thead><tbody>
<?php foreach ($appointmentHistory as $event): ?><tr><td><?= e(\Panasalud\ModuleService::localTime($event['changed_at'])) ?></td><td><?= e($event['old_status']??'—') ?></td><td><?= e($event['new_status']) ?></td><td><?= e($event['actor']) ?></td><td><?= e($event['reason']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
