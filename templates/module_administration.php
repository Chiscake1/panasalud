<p class="eyebrow">Administración de la aplicación</p>
<h2>Administración</h2>
<p class="back-link"><a href="<?= e($basePath) ?>/staff/home"><svg class="icon"><use href="#i-back"/></svg>Volver a mi panel</a></p>
<?php require __DIR__.'/module_navigation.php'; ?>
<?php if (!empty($canManageUsers)): ?><p><a class="button button-primary" href="<?= e($basePath) ?>/staff/users">Administrar usuarios y roles</a></p><?php endif; ?>
<h3>Centros de atención</h3>
<div class="table-scroll"><table><thead><tr><th>Código</th><th>Centro</th></tr></thead><tbody>
<?php foreach ($centers as $center): ?><tr><td><?= e($center['code']) ?></td><td><?= e($center['name']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<h3>Especialidades</h3>
<ul><?php foreach ($specialties as $specialty): ?><li><?= e($specialty['name']) ?></li><?php endforeach; ?></ul>
