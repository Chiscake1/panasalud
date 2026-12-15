<?php
// Presentación: agrupa los cupos por día a partir de start_local (d/m/Y H:i).
$weekdays = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];
$months = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$slotDays = [];
foreach ($rows as $row) {
    [$day] = explode(' ', $row['start_local']);
    $slotDays[$day][] = $row;
}
$dayLabel = static function (string $day) use ($weekdays, $months): string {
    $date = \DateTimeImmutable::createFromFormat('!d/m/Y', $day);
    return $date ? $weekdays[(int)$date->format('w')].' '.$date->format('j').' de '.$months[(int)$date->format('n') - 1] : $day;
};
$timeOf = static fn(string $local): string => explode(' ', $local)[1] ?? $local;
$initials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim(preg_replace('/^(Dr\.?|Dra\.?)\s+/i', '', $name)));
    return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
};
?>
<p class="back-link"><a href="<?= e($basePath) ?>/patient/home"><svg class="icon"><use href="#i-back"/></svg>Volver a mi panel</a></p>
<div class="page-head">
<p class="eyebrow">Portal de pacientes</p>
<h2>Reservar cita</h2>
<p class="lede">Consulta los cupos futuros y elige dónde y con quién atenderte. La cita se reserva únicamente al confirmar.</p>
</div>
<?php require __DIR__.'/module_navigation.php'; ?>
<ol class="booking-steps" aria-label="Pasos de la reserva">
<li class="is-current"><span>1</span>Elige un cupo</li><li><span>2</span>Confirma</li><li><span>3</span>Listo</li>
</ol>
<form method="get" action="<?= e($basePath) ?>/patient/availability" class="filter-card">
<div class="filter-field"><label for="booking-center"><svg class="icon"><use href="#i-building"/></svg>Centro</label>
<select id="booking-center" name="center_id"><option value="">Todos los centros disponibles</option><?php foreach ($centers as $item): ?><option value="<?= e($item['id']) ?>" <?= $filters['center_id']===(int)$item['id']?'selected':'' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select></div>
<div class="filter-field"><label for="booking-specialty"><svg class="icon"><use href="#i-steth"/></svg>Especialidad</label>
<select id="booking-specialty" name="specialty_id"><option value="">Todas las especialidades disponibles</option><?php foreach ($specialties as $item): ?><option value="<?= e($item['id']) ?>" <?= $filters['specialty_id']===(int)$item['id']?'selected':'' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select></div>
<div class="filter-field"><label for="booking-doctor"><svg class="icon"><use href="#i-user"/></svg>Médico</label>
<select id="booking-doctor" name="doctor_id"><option value="">Todos los médicos disponibles</option><?php foreach ($doctors as $item): ?><option value="<?= e($item['id']) ?>" <?= $filters['doctor_id']===(int)$item['id']?'selected':'' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select></div>
<div class="filter-field"><label for="booking-date"><svg class="icon"><use href="#i-calendar"/></svg>Fecha de atención (opcional)</label>
<input id="booking-date" type="date" name="date" value="<?= e($filters['date']) ?>" min="<?= e($today) ?>" max="<?= e($lastDay) ?>"></div>
<div class="filter-actions">
<button class="button button-primary" type="submit"><svg class="icon"><use href="#i-search"/></svg>Buscar disponibilidad</button>
<a class="button button-ghost" href="<?= e($basePath) ?>/patient/availability">Limpiar filtros</a>
</div>
<p class="field-hint">Sin fecha se consultan los próximos 30 días. Las fechas y horas corresponden a Panamá.</p>
</form>
<div class="results-head"><h3>Cupos disponibles</h3><?php if ($rows): ?><span class="count-pill"><?= e(count($rows)) ?> cupos</span><?php endif; ?></div>
<?php if (!$rows): ?>
<div class="empty-state"><span class="feature-icon"><svg class="icon"><use href="#i-calendar"/></svg></span><strong>Sin cupos para esta búsqueda</strong><p>No hay cupos disponibles para esta combinación. Cambia los filtros o vuelve a consultar más adelante.</p></div>
<?php else: ?>
<?php foreach ($slotDays as $day => $daySlots): ?>
<section class="slot-day" aria-label="<?= e($dayLabel($day)) ?>">
<h4 class="slot-day-title"><svg class="icon"><use href="#i-calendar"/></svg><?= e($dayLabel($day)) ?><small><?= e($day) ?></small></h4>
<div class="slot-list">
<?php foreach ($daySlots as $row): ?>
<article class="slot-card">
<span class="avatar" aria-hidden="true"><?= e($initials($row['doctor_name'])) ?></span>
<div class="slot-info">
<strong><?= e($row['doctor_name']) ?></strong>
<span class="slot-specialty"><?= e($row['specialty_name']) ?></span>
<span class="slot-meta"><svg class="icon"><use href="#i-pin"/></svg><?= e($row['center_name']) ?></span>
</div>
<div class="slot-time"><svg class="icon"><use href="#i-clock"/></svg><span><?= e($timeOf($row['start_local'])) ?></span><small>a <?= e($timeOf($row['end_local'])) ?></small></div>
<a class="button button-primary" href="<?= e($basePath) ?>/patient/book?slot_id=<?= e((int)$row['id']) ?>">Seleccionar</a>
</article>
<?php endforeach; ?>
</div>
</section>
<?php endforeach; ?>
<?php endif; ?>
<?php if ($more): ?><p class="notice notice-info">Se muestran los primeros 200 cupos. Selecciona una fecha, centro o médico para acotar la búsqueda.</p><?php endif; ?>
