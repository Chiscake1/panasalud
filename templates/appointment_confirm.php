<p class="back-link"><a href="<?= e($basePath) ?>/patient/availability"><svg class="icon"><use href="#i-back"/></svg>Volver a los cupos</a></p>
<div class="page-head">
<p class="eyebrow">Portal de pacientes</p>
<h2>Confirma tu cita</h2>
<p class="lede">Revisa los datos antes de reservar. El cupo puede ser seleccionado por otra persona hasta que completes la confirmación.</p>
</div>
<?php require __DIR__.'/module_navigation.php'; ?>
<ol class="booking-steps" aria-label="Pasos de la reserva">
<li class="is-done"><span>1</span>Elige un cupo</li><li class="is-current"><span>2</span>Confirma</li><li><span>3</span>Listo</li>
</ol>
<div class="summary-card">
<div class="summary-when"><svg class="icon"><use href="#i-calendar"/></svg><div><small>Fecha y hora</small><strong><?= e($slot['start_local']) ?></strong><span>hasta <?= e($slot['end_local']) ?> (Panamá)</span></div></div>
<dl class="summary-list">
<div><dt><svg class="icon"><use href="#i-user"/></svg>Médico</dt><dd><?= e($slot['doctor_name']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-steth"/></svg>Especialidad</dt><dd><?= e($slot['specialty_name']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-building"/></svg>Centro</dt><dd><?= e($slot['center_name']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-clock"/></svg>Inicio</dt><dd><?= e($slot['start_local']) ?></dd></div>
<div><dt><svg class="icon"><use href="#i-clock"/></svg>Fin</dt><dd><?= e($slot['end_local']) ?></dd></div>
</dl>
<p class="form-footnote">Fechas y horas de Panamá. La cita se asignará a tu propia cuenta de paciente.</p>
<form method="post" action="<?= e($basePath) ?>/patient/book" class="summary-actions">
<input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="slot_id" value="<?= e((int)$slot['id']) ?>">
<button class="button button-primary" type="submit"><svg class="icon"><use href="#i-calendar-check"/></svg>Confirmar reserva</button>
<a class="button button-ghost" href="<?= e($basePath) ?>/patient/availability">Volver sin reservar</a>
</form>
</div>
