<?php $confirmed = $appointment['status']==='CONFIRMADA'; ?>
<ol class="booking-steps" aria-label="Pasos de la reserva">
<li class="is-done"><span>1</span>Elige un cupo</li><li class="is-done"><span>2</span>Confirma</li><li class="<?= $confirmed ? 'is-done' : 'is-current' ?>"><span>3</span>Listo</li>
</ol>
<div class="summary-card result-card">
<div class="result-head<?= $confirmed ? ' is-success' : '' ?>">
<span class="result-icon" aria-hidden="true"><svg class="icon"><use href="#<?= $confirmed ? 'i-check' : 'i-calendar' ?>"/></svg></span>
<p class="eyebrow">Portal de pacientes</p>
<h2><?= $confirmed?'Cita confirmada':'Detalle de tu cita' ?></h2>
<p class="status-line" role="status">Cita número <?= e((int)$appointment['id']) ?> · <span class="badge <?= $confirmed ? 'badge-success' : '' ?>"><?= e($appointment['status']) ?></span></p>
</div>
<?php require __DIR__.'/module_navigation.php'; ?>
<div class="summary-when"><svg class="icon"><use href="#i-calendar"/></svg><div><small>Fecha y hora</small><strong><?= e($appointment['start_local']) ?></strong><span>hasta <?= e($appointment['end_local']) ?> (Panamá)</span></div></div>
<dl class="summary-list">
<div><dt><svg class="icon"><use href="#i-user"/></svg>Médico</dt><dd><?= e($appointment['doctor_name']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-steth"/></svg>Especialidad</dt><dd><?= e($appointment['specialty_name']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-building"/></svg>Centro</dt><dd><?= e($appointment['center_name']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-clock"/></svg>Inicio</dt><dd><?= e($appointment['start_local']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-clock"/></svg>Fin</dt><dd><?= e($appointment['end_local']) ?></dd></div>
</dl>
<p class="form-footnote">Fechas y horas de Panamá.</p>
<div class="summary-actions">
<a class="button button-primary" href="<?= e($basePath) ?>/patient/appointments?id=<?= e((int)$appointment['id']) ?>"><svg class="icon"><use href="#i-list"/></svg>Consultar mi cita</a>
<a class="button button-ghost" href="<?= e($basePath) ?>/patient/home">Ir a mi panel</a>
</div>
</div>
