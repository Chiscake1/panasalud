<?php
$hasPortalSession = isset($_SESSION['auth']['user_id']) && ($_SESSION['auth']['portal'] ?? '') === APP_PORTAL;
$returnPath = APP_PORTAL === 'public' ? '/access' : ($hasPortalSession ? '/'.APP_PORTAL.'/home' : login_path());
$returnLabel = $hasPortalSession ? 'Volver a mi panel' : (APP_PORTAL === 'staff' ? 'Ir al acceso del personal' : (APP_PORTAL === 'patient' ? 'Ir al acceso de pacientes' : 'Ver opciones de acceso'));
?>
<p class="eyebrow">PanaSalud</p>
<h2><?= e($title ?? 'Solicitud no disponible') ?></h2>
<p class="lede"><?= e($message ?? 'No se pudo completar la solicitud.') ?></p>
<p class="form-footnote"><a href="<?= e($basePath . $returnPath) ?>"><?= e($returnLabel) ?></a></p>
