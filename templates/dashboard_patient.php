<?php
$moduleIcons = ['/patient/availability'=>['i-calendar-plus','Busca cupos por centro, especialidad, médico y fecha, y reserva en segundos.'],
    '/patient/appointments'=>['i-list','Revisa tus citas reservadas, su estado e historial.']];
?>
<section class="welcome-banner">
<div>
<p class="eyebrow">Área personal</p>
<h2>Hola, <?= e($displayName) ?></h2>
<p class="lede">¿Qué necesitas hoy? Desde aquí gestionas tus citas médicas.</p>
</div>
<span class="welcome-icon" aria-hidden="true"><svg class="icon"><use href="#i-heart"/></svg></span>
</section>
<?php if (!empty($moduleLinks)): ?>
<nav class="quick-grid" aria-label="Acciones disponibles">
<?php foreach ($moduleLinks as $i => $link): [$icon, $hint] = $moduleIcons[$link['path']] ?? ['i-arrow', '']; ?>
<a class="quick-card<?= $i === 0 ? ' is-primary' : '' ?>" href="<?= e($basePath . $link['path']) ?>">
<span class="feature-icon"><svg class="icon"><use href="#<?= e($icon) ?>"/></svg></span>
<span class="quick-body"><strong><?= e($link['label']) ?></strong><?php if ($hint): ?><small><?= e($hint) ?></small><?php endif; ?></span>
<svg class="icon quick-arrow" aria-hidden="true"><use href="#i-arrow"/></svg>
</a>
<?php endforeach; ?>
</nav>
<?php else: ?>
<p class="notice notice-info">Tu cuenta no tiene acciones de citas habilitadas en este momento.</p>
<?php endif; ?>
<div class="info-strip">
<div><svg class="icon"><use href="#i-clock"/></svg><span>Las fechas y horas corresponden a Panamá.</span></div>
<div><svg class="icon"><use href="#i-shield"/></svg><span>Por seguridad, la sesión se cierra tras un periodo de inactividad.</span></div>
</div>
