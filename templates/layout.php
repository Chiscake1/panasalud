<?php
// Presentación: el modo de página se deduce de los datos que ya recibe la vista.
$appShell = $authSession || !empty($widePage);
$currentPath = substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen($basePath)) ?: '/';
$homePath = APP_PORTAL === 'public' ? '/' : '/'.APP_PORTAL.'/home';
$navLinks = $moduleLinks ?? [];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="app-base-path" content="<?= e($basePath) ?>">
    <?php if ($authSession): ?>
    <meta name="session-logout-path" content="<?= e($basePath . logout_path()) ?>">
    <meta name="session-login-path" content="<?= e($basePath . login_path()) ?>">
    <meta name="session-keepalive-path" content="<?= e($basePath . keepalive_path()) ?>">
    <meta name="session-idle-seconds" content="<?= e(SESSION_IDLE_SECONDS) ?>">
    <meta name="session-csrf" content="<?= e($csrf) ?>">
    <?php endif; ?>
    <title><?= e($title) ?> | Centro Médico PanaSalud</title>
    <meta name="theme-color" content="#0a3f94">
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/app.css">
    <script src="<?= e($basePath) ?>/assets/app.js" defer></script>
</head>
<body class="<?= $authSession ? 'auth-session' : '' ?> <?= !empty($widePage) ? 'wide-page' : '' ?> <?= $appShell ? 'app-shell' : 'split-shell' ?> portal-<?= e(APP_PORTAL) ?> view-<?= e($view) ?>">
<svg class="icon-sprite" aria-hidden="true" focusable="false">
    <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="4.5" width="18" height="16.5" rx="3"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></symbol>
    <symbol id="i-calendar-plus" viewBox="0 0 24 24"><rect x="3" y="4.5" width="18" height="16.5" rx="3"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M12 12.5v5M9.5 15h5"/></symbol>
    <symbol id="i-calendar-check" viewBox="0 0 24 24"><rect x="3" y="4.5" width="18" height="16.5" rx="3"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M9 15l2 2 4-4"/></symbol>
    <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="i-pin" viewBox="0 0 24 24"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></symbol>
    <symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>
    <symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/></symbol>
    <symbol id="i-steth" viewBox="0 0 24 24"><path d="M5 3v6a5 5 0 0 0 10 0V3M5 3h2M13 3h2M10 14v2a5 5 0 0 0 10 0v-2"/><circle cx="20" cy="12" r="2"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 3 4.5 6v6c0 4.5 3.2 7.8 7.5 9 4.3-1.2 7.5-4.5 7.5-9V6z"/><path d="m9 12 2 2 4-4"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
    <symbol id="i-back" viewBox="0 0 24 24"><path d="M19 12H5M11 6l-6 6 6 6"/></symbol>
    <symbol id="i-logout" viewBox="0 0 24 24"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 8l-4 4 4 4M6 12h10"/></symbol>
    <symbol id="i-home" viewBox="0 0 24 24"><path d="M3.5 10.5 12 3.5l8.5 7V20a1 1 0 0 1-1 1h-5v-6h-5v6h-5a1 1 0 0 1-1-1z"/></symbol>
    <symbol id="i-list" viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M8 8h8M8 12h8M8 16h5"/></symbol>
    <symbol id="i-building" viewBox="0 0 24 24"><path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M2.5 21h19M8 7h4M8 11h4M8 15h4M10 11V7"/></symbol>
    <symbol id="i-mail" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="4.5" y="10.5" width="15" height="10.5" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></symbol>
    <symbol id="i-settings" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M4.6 4.6l2.1 2.1M17.3 17.3l2.1 2.1M2.5 12h3M18.5 12h3M4.6 19.4l2.1-2.1M17.3 6.7l2.1-2.1"/></symbol>
    <symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V4M4 20h16M8 16v-5M12 16V8M16 16v-3"/></symbol>
    <symbol id="i-box" viewBox="0 0 24 24"><path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5z"/><path d="M3.5 7.5 12 12l8.5-4.5M12 12v9"/></symbol>
    <symbol id="i-x" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/></symbol>
    <symbol id="i-phone" viewBox="0 0 24 24"><path d="M5 3.5h3.5l1.8 4.5-2.3 1.4a11 11 0 0 0 6.6 6.6l1.4-2.3 4.5 1.8V19a2 2 0 0 1-2 2A16.5 16.5 0 0 1 3 5.5a2 2 0 0 1 2-2z"/></symbol>
    <symbol id="i-instagram" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.3 6.7h.01"/></symbol>
    <symbol id="i-facebook" viewBox="0 0 24 24"><path d="M14.5 21v-7.5h2.7l.4-3.2h-3.1V8.4c0-.9.3-1.6 1.6-1.6h1.7V4a21 21 0 0 0-2.5-.1c-2.5 0-4.1 1.5-4.1 4.2v2.3H8.4v3.2h2.8V21"/></symbol>
    <symbol id="i-heart" viewBox="0 0 24 24"><path d="M12 20s-8-4.8-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 9c0 6.2-8 11-8 11z"/><path d="M7.5 11.5h2.5l1.2-2.5 1.8 5 1.2-2.5h2.3"/></symbol>
</svg>
<div class="site-shell">
    <header class="site-header">
        <div class="topbar">
            <div class="container topbar-inner">
                <span class="topbar-contact"><a href="tel:+5073001234"><svg class="icon"><use href="#i-phone"/></svg> +507 300-1234</a><a href="mailto:contacto@panasalud.com"><svg class="icon"><use href="#i-mail"/></svg> contacto@panasalud.com</a></span>
                <span class="topbar-note">Que vivir con salud, sea tu mejor historia.</span>
            </div>
        </div>
        <div class="container header-inner">
            <a class="brand" href="<?= e($basePath . ($authSession ? $homePath : '/')) ?>" aria-label="Centro Médico PanaSalud, inicio">
                <span class="brand-logo"><img src="<?= e($basePath) ?>/assets/img/logo.png" alt="Centro Médico PanaSalud" width="1024" height="512"></span>
                <?php if (APP_PORTAL !== 'public'): ?><small class="brand-portal"><?= APP_PORTAL === 'staff' ? 'Portal del personal' : 'Portal de pacientes' ?></small><?php endif; ?>
            </a>
            <?php if ($authSession): ?>
            <nav class="app-nav" aria-label="Módulos autorizados">
                <a href="<?= e($basePath . $homePath) ?>"<?= $currentPath === $homePath ? ' aria-current="page"' : '' ?>><svg class="icon"><use href="#i-home"/></svg>Mi panel</a>
                <?php foreach ($navLinks as $link): ?>
                <a href="<?= e($basePath . $link['path']) ?>"<?= $currentPath === $link['path'] ? ' aria-current="page"' : '' ?>><?= e($link['label']) ?></a>
                <?php endforeach; ?>
            </nav>
            <form method="post" action="<?= e($basePath . logout_path()) ?>" class="header-logout">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <button class="button button-ghost" type="submit"><svg class="icon"><use href="#i-logout"/></svg><span>Cerrar sesión</span></button>
            </form>
            <?php elseif (APP_PORTAL === 'public'): ?>
            <nav class="public-nav" aria-label="Navegación principal">
                <a href="<?= e($basePath) ?>/#como-funciona">Cómo agendar</a>
                <a href="<?= e($basePath) ?>/#centros">Centros</a>
                <a href="<?= e($basePath) ?>/#contacto">Contacto</a>
            </nav>
            <div class="header-actions">
                <a class="button button-primary" href="<?= e($basePath) ?>/access"><svg class="icon"><use href="#i-user"/></svg><span>Ingresar</span></a>
            </div>
            <?php else: ?>
            <div class="header-actions">
                <a class="button button-ghost" href="<?= e($basePath) ?>/"><svg class="icon"><use href="#i-back"/></svg><span>Volver al inicio</span></a>
            </div>
            <?php endif; ?>
        </div>
    </header>
    <?php if ($view === 'home'): ?>
    <main class="main-area home-main">
        <?= $content ?>
    </main>
    <?php elseif ($appShell): ?>
    <main class="main-area">
        <div class="container page">
            <?= $content ?>
        </div>
    </main>
    <?php else: ?>
    <main class="main-area split-area">
        <div class="container split-grid">
            <section class="form-area" aria-label="<?= e($title) ?>">
                <div class="form-panel">
                    <?= $content ?>
                </div>
            </section>
        </div>
    </main>
    <?php endif; ?>
    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-brand">
                <span class="footer-logo"><img src="<?= e($basePath) ?>/assets/img/logo.png" alt="Centro Médico PanaSalud" width="1024" height="512" loading="lazy"></span>
                <p class="footer-slogan">Que vivir con salud, sea tu mejor historia.</p>
            </div>
            <div class="footer-col">
                <strong>Contacto</strong>
                <a href="tel:+5073001234"><svg class="icon"><use href="#i-phone"/></svg> +507 300-1234</a>
                <a href="mailto:contacto@panasalud.com"><svg class="icon"><use href="#i-mail"/></svg> contacto@panasalud.com</a>
                <span><svg class="icon"><use href="#i-clock"/></svg> Lun. a vie., 7:00 a. m. a 7:00 p. m.</span>
            </div>
            <div class="footer-col">
                <strong>Síguenos</strong>
                <span class="footer-social"><a href="https://www.instagram.com/panasalud.pa" target="_blank" rel="noopener noreferrer" aria-label="Instagram"><svg class="icon"><use href="#i-instagram"/></svg></a><a href="https://www.facebook.com/panasalud.pa" target="_blank" rel="noopener noreferrer" aria-label="Facebook"><svg class="icon"><use href="#i-facebook"/></svg></a><a href="mailto:contacto@panasalud.com" aria-label="Correo"><svg class="icon"><use href="#i-mail"/></svg></a></span>
            </div>
        </div>
        <div class="container footer-bottom">
            <span>© <?= e(date('Y')) ?> Centro Médico PanaSalud</span>
            <span><svg class="icon"><use href="#i-shield"/></svg> Acceso protegido · Horarios en hora de Panamá</span>
        </div>
    </footer>
</div>
</body>
</html>
