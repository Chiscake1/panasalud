<?php
$moduleIcons = ['/staff/appointments'=>'i-list','/staff/agenda'=>'i-calendar','/staff/scheduling'=>'i-calendar-plus',
    '/staff/resources'=>'i-box','/staff/audit'=>'i-chart','/staff/administration'=>'i-settings',
    '/staff/cancellations'=>'i-x','/staff/coordination'=>'i-building'];
?>
<section class="welcome-banner">
<div>
<p class="eyebrow">Área institucional</p>
<h2>Hola, <?= e($displayName) ?></h2>
<p class="lede">Acceso autorizado según tus roles y permisos asignados.</p>
<div class="role-list" aria-label="Roles asignados">
    <?php foreach ($roles as $role): ?><span class="role-tag"><?= e($role) ?></span><?php endforeach; ?>
</div>
</div>
<span class="welcome-icon" aria-hidden="true"><svg class="icon"><use href="#i-steth"/></svg></span>
</section>
<?php if (!empty($moduleLinks) || !empty($canManageUsers)): ?>
<h3 class="section-title">Módulos</h3>
<nav class="quick-grid" aria-label="Módulos autorizados">
<?php foreach ($moduleLinks as $link): ?>
<a class="quick-card" href="<?= e($basePath . $link['path']) ?>">
<span class="feature-icon"><svg class="icon"><use href="#<?= e($moduleIcons[$link['path']] ?? 'i-arrow') ?>"/></svg></span>
<span class="quick-body"><strong><?= e($link['label']) ?></strong></span>
<svg class="icon quick-arrow" aria-hidden="true"><use href="#i-arrow"/></svg>
</a>
<?php endforeach; ?>
<?php if (!empty($canManageUsers)): ?>
<a class="quick-card" href="<?= e($basePath) ?>/staff/users">
<span class="feature-icon"><svg class="icon"><use href="#i-users"/></svg></span>
<span class="quick-body"><strong>Administrar usuarios</strong></span>
<svg class="icon quick-arrow" aria-hidden="true"><use href="#i-arrow"/></svg>
</a>
<?php endif; ?>
</nav>
<?php endif; ?>
<details class="panel-details">
<summary><h3 class="section-title">Permisos disponibles</h3><span class="count-pill"><?= e(count($permissions)) ?></span></summary>
<?php if ($permissions === []): ?>
    <p class="form-footnote">No hay permisos asignados para esta cuenta.</p>
<?php else: ?>
    <ul class="permission-list">
        <?php foreach ($permissions as $permission): ?>
            <li><strong><?= e($permission['module_name']) ?></strong><span><?= e($permission['description']) ?></span><small><?= e($permission['permission_code']) ?> · <?= e($permission['scope']) ?> · <?= e($permission['role_code']) ?><?= !empty($permission['center_name']) ? ' · '.e($permission['center_name']) : '' ?></small></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
</details>
<p class="form-footnote"><a href="<?= e($basePath) ?>/patient/login">Ir al acceso de paciente</a>. Cada acceso requiere su propia autenticación.</p>
