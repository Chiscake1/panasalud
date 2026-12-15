# Panasalud, primera entrega

Aplicación PHP 8.3 para registro e inicio de sesión de pacientes y acceso separado para personal. Se conecta a la base MariaDB `cibv_app` y aprovecha `usuarios`, `patients`, `roles`, `user_roles`, `login_attempts` y `v_user_permissions`.

## Preparación

1. Instala Composer y dependencias desde esta carpeta:

   ```bash
   composer install --no-dev --classmap-authoritative
   ```

   Se usan PHPMailer para SMTP y PHP dotenv para configuración externa.

2. Copia `.env.example` a `.env`. Como MariaDB está en otro servidor, reemplaza `DB_HOST` por su IP privada o nombre DNS y verifica que `DB_PORT` coincida con el puerto configurado (habitualmente `3306`). Que los servidores respondan a `ping` solo confirma conectividad ICMP; no confirma que el puerto MariaDB esté abierto, que acepte conexiones remotas ni que el usuario tenga permisos desde el host web. Genera una clave nueva con:

   ```bash
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```

   Coloca el resultado en `APP_KEY`. Configura las credenciales MariaDB de mínimo privilegio y el SMTP; nunca guardes `.env` en control de versiones. En el servidor de base, limita el firewall al host web, autoriza el usuario MariaDB solo desde ese host y usa TLS si la conexión cruza una red no confiable.

3. Antes de aplicar las migraciones, respalda la base y verifica el esquema. Revisa y ejecuta manualmente `database/migrations/001_patient_auth.sql` y `database/migrations/002_password_history.sql` en `cibv_app`. La app no ejecuta DDL automáticamente. La segunda migración crea el historial que impide reutilizar la contraseña inmediatamente anterior.

4. Configura el document root del virtual host en `public/`, habilita `mod_rewrite` si usas Apache y sirve el sitio únicamente por HTTPS en entornos compartidos.

5. Para pruebas locales sin SMTP externo, configura Mailpit y deja `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, sin credenciales. Los mensajes de prueba se consultan en la interfaz local de Mailpit; no se debe registrar PIN en logs.

## Flujos incluidos

- Registro de paciente con nombre, cédula, fecha de nacimiento, correo y contraseña. La cuenta queda inactiva hasta verificar el correo.
- Acceso de paciente por correo + contraseña + PIN de correo de un solo uso.
- Acceso separado para personal por usuario o correo + contraseña + PIN. Solo admite `APP_ADMIN`, `CENTER_ADMIN`, `DIRECTOR`, `DOCTOR` y `SECRETARY`.
- Recuperación de contraseña de pacientes mediante PIN y actualización obligatoria de contraseña para cuentas de personal marcadas con `must_change_password`.
- Panel de personal que lee los permisos existentes en `v_user_permissions`; no implementa todavía operaciones de citas ni módulos administrativos.
- Recargar el panel de paciente cierra la sesión mediante una petición autenticada del navegador. Esta conducta requiere JavaScript habilitado.

## Controles aplicados

- PDO con consultas preparadas y emulación desactivada; errores técnicos se registran sin mostrarse al usuario.
- Contraseñas con Argon2id cuando PHP lo ofrece y fallback a `PASSWORD_DEFAULT`; mínimo 12 caracteres con mayúscula, minúscula, número y carácter especial.
- PIN criptográficamente aleatorio de seis dígitos, almacenado como HMAC, con caducidad de 10 minutos, un solo uso, máximo cinco intentos, tres envíos por cuenta/propósito y diez envíos por IP en 15 minutos.
- Mitigación de fuerza bruta por identificador e IP seudonimizados en `login_attempts`, más bloqueo temporal de la cuenta.
- Sesiones solo por cookie, `HttpOnly`, `SameSite=Lax`, `Secure` bajo HTTPS, regeneración tras autenticación, inactividad de 15 minutos y límite absoluto de ocho horas.
- Tokens CSRF en operaciones POST, cabeceras de seguridad, CSP, escape de salida HTML y respuestas sin caché.

## Límites y revisión antes de producción

- No se ha ejecutado la migración ni se ha probado conexión, credenciales, entrega SMTP o la vista de permisos contra `cibv_app`.
- No hay texto institucional de privacidad/versionado ni flujo de consentimiento persistido; no usar datos reales hasta aprobarlo.
- La pantalla de personal muestra permisos como referencia, pero la primera entrega no contiene acciones protegidas de citas. Cada endpoint futuro deberá autorizarse en servidor con permiso y alcance (`SELF`, `ASSIGNED`, `CENTER`, `GLOBAL`), no solo ocultar controles.
- Validar la cédula según las reglas oficiales del país antes de producción. No almacenar diagnósticos ni datos clínicos en esta etapa.
- Configurar HTTPS, SMTP real, rotación/retención de auditoría y alertas operativas antes de producción. Mailpit es solo para pruebas locales.
- Las cuentas de personal se aprovisionan en la base por administradores; no hay formulario público para roles privilegiados.