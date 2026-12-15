(() => {
    if (!document.body.classList.contains('auth-session')) return;
    const value = name => document.querySelector(`meta[name="${name}"]`)?.content;
    const logoutPath = value('session-logout-path');
    const loginPath = value('session-login-path');
    const keepalivePath = value('session-keepalive-path');
    const csrf = value('session-csrf');
    const idleMs = (Number(value('session-idle-seconds')) || 1200) * 1000;
    // La actividad se comparte entre pestañas para que una pestaña quieta no cierre
    // la sesión de otra en uso.
    const activityKey = 'panasalud-last-activity';
    const logoutKey = 'panasalud-logout';
    const storage = {
        get: key => { try { return Number(localStorage.getItem(key)) || 0; } catch (_) { return 0; } },
        set: (key, val) => { try { localStorage.setItem(key, String(val)); } catch (_) {} },
    };
    let closing = false;
    let lastActivity = Date.now();
    let lastPing = Date.now();
    const goToLogin = () => { closing = true; window.location.replace(loginPath); };
    const closeSession = async () => {
        if (closing) return;
        closing = true;
        document.documentElement.style.visibility = 'hidden';
        try {
            if (!logoutPath || !loginPath || !csrf) throw new Error('Missing session metadata');
            const response = await fetch(logoutPath, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {'X-CSRF-Token': csrf, 'X-Requested-With': 'fetch'}
            });
            if (response.status !== 204) throw new Error('Logout failed');
            storage.set(logoutKey, Date.now());
            window.location.replace(loginPath);
        } catch (_) {
            document.body.textContent = 'No se pudo confirmar el cierre de sesión. Cierra esta pestaña y vuelve a intentarlo cuando tengas conexión.';
            document.documentElement.style.visibility = 'visible';
        }
    };
    const keepAlive = async () => {
        lastPing = Date.now();
        try {
            const response = await fetch(keepalivePath, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {'X-CSRF-Token': csrf, 'X-Requested-With': 'fetch'}
            });
            if (response.status !== 204) goToLogin();
        } catch (_) {
            // Sin conexión: se reintenta en la siguiente comprobación si sigue habiendo actividad.
        }
    };
    const markActive = () => {
        const now = Date.now();
        if (now - lastActivity < 1000) return;
        lastActivity = now;
        storage.set(activityKey, now);
    };

    const navigation = performance.getEntriesByType('navigation')[0];
    if (navigation?.type === 'reload') { closeSession(); return; }
    window.addEventListener('pageshow', event => {
        if (event.persisted) closeSession();
    });
    window.addEventListener('storage', event => {
        if (event.key === logoutKey) goToLogin();
    });
    ['pointerdown', 'pointermove', 'keydown', 'wheel', 'scroll', 'touchstart'].forEach(type =>
        window.addEventListener(type, markActive, {passive: true, capture: true}));
    storage.set(activityKey, lastActivity);

    // Cada 30 s: cierra si nadie ha interactuado en ninguna pestaña durante el límite;
    // si hubo actividad en esta pestaña desde el último aviso, renueva la sesión del servidor.
    window.setInterval(() => {
        if (closing) return;
        const latest = Math.max(lastActivity, storage.get(activityKey));
        if (Date.now() - latest >= idleMs) { closeSession(); return; }
        if (keepalivePath && lastActivity > lastPing) keepAlive();
    }, 30000);
})();
