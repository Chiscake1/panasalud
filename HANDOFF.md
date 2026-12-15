# Handoff técnico: Panasalud

Fecha de estado: 2026-10-20

## Contexto y alcance

Proyecto ubicado en `/var/www/panasaludprueba`. Primera entrega enfocada en autenticación y registro, no en implementar todavía la gestión funcional de citas. La base existente que el usuario indicó reutilizar es MariaDB `cibv_app`, alojada en otro servidor.

El usuario proporcionó el esquema de `cibv_app`. Entre las tablas relevantes están `usuarios`, `patients`, `roles`, `user_roles`, `login_attempts`, `modules`, `permissions`, `role_permissions`, `audit_events` y la vista `v_user_permissions`. La tabla `patients` original tenía `user_id` y `birth_date`; `usuarios` incluye `email`, `password_hash`, `active`, `failed_login_attempts`, `locked_until` y `must_change_password`.

Roles existentes confirmados:

- `APP_ADMIN`: administración global de la aplicación y auditoría.
- `CENTER_ADMIN`: coordinación y recursos del centro.
- `DIRECTOR`: aprobación de cancelaciones/recursos.
- `DOCTOR`: agenda y citas asignadas.
- `PATIENT`: autoservicio de citas.
- `SECRETARY`: recepción y coordinación.

Los módulos/permisos de la consulta del usuario incluyen `ADMINISTRATION`, `AUDIT`, `APPOINTMENTS`, `COORDINATION`, `MEDICAL_AGENDA` y `RESOURCES`. No crear roles duplicados. El esquema compartido no mostraba una tabla de reservas de citas; esa funcionalidad quedó fuera de esta primera entrega.

## Implementado

- PHP 8.3 con PDO/MariaDB, PSR-4 bajo `Panasalud\`, PHPMailer y `vlucas/phpdotenv`.
- Registro de pacientes con nombre, cédula, fecha de nacimiento, correo y contraseña; se asigna únicamente el rol `PATIENT` y la cuenta espera verificación por correo.
- Inicio de sesión separado: paciente por correo/contraseña; personal por usuario o correo/contraseña. Ambos requieren PIN por correo después de la contraseña.
- Recuperación de contraseña de pacientes por PIN. Personal con `must_change_password` debe actualizarla al entrar.
- Panel de personal que consulta `v_user_permissions`; es de lectura y no ejecuta acciones de citas.
- Protección de contraseñas con Argon2id cuando está disponible, validación de mínimo 12 caracteres, CSRF, consultas preparadas, escape HTML, CSP y cabeceras de seguridad.
- PIN aleatorio de seis dígitos, HMAC en base, caducidad de diez minutos, un uso, cinco intentos, límites de envío por cuenta e IP.
- Defensa de fuerza bruta con `login_attempts`, bloqueo de cuenta, expiración/inactividad de sesión y regeneración de ID.
- Recargar el panel de paciente intenta cerrar la sesión vía POST autenticado desde JavaScript. No es requisito para el panel de personal y requiere JavaScript habilitado.
- No se muestra al usuario el detalle de excepciones de MariaDB/PHP.

## Archivos relevantes

- `public/index.php`: rutas y flujo HTTP.
- `public/router.php`: router para `php -S`.
- `src/AuthService.php`: autenticación, registro, PIN, recuperación, sesiones y roles.
- `src/Security.php`: hash/digest, límites y política de contraseña.
- `src/Database.php`: conexión PDO leyendo variables de entorno.
- `src/Mailer.php`: envío de PIN por SMTP.
- `src/bootstrap.php`: Dotenv, sesión, CSRF, cabeceras y helpers.
- `database/migrations/001_patient_auth.sql`: cambios requeridos en MariaDB.
- `templates/` y `public/assets/`: formularios, paneles y estilos.
- `README.md`: instalación, configuración y controles.
- `composer.json` y `composer.lock`: dependencias.

## Estado del entorno

- PHP 8.3 está instalado.
- En la última comprobación existen `.env`, `vendor/autoload.php` y `composer.lock`; por lo tanto Composer/dependencias se instalaron después de la comprobación inicial.
- La prueba PHP PDO de solo lectura falló con SQLSTATE/driver `1045`. MariaDB respondió, pero rechazó la autenticación. Revisar `DB_USER`, `DB_PASSWORD` y que la cuenta MariaDB esté autorizada para conectarse desde la IP de origen real del servidor web. No inferir esa IP a partir de que ambos servidores respondan a ping: puede haber NAT.
- No se ha confirmado que `database/migrations/001_patient_auth.sql` se haya ejecutado. No ejecutarla sin respaldo. Requiere agregar `patients.identity_number`, `usuarios.auth_version` y crear `auth_email_codes`.
- SMTP/Mailpit no está probado ni confirmado.
- No se ha iniciado ni probado la app en navegador porque DB y correo no están listos.
- La sintaxis PHP y pruebas locales de política de contraseña pasaron en la sesión previa; no hubo prueba integrada contra la base.

## Próximos pasos

1. Proteger archivos de configuración. La última inspección vio `.env` con permisos `664` y un archivo `..env.swp` también con `664`. No se leyó el contenido; el swap podría contener secretos. Cierra el editor que lo creó y, solo si confirmas que está obsoleto, elimina el swap. Restringe lectura de `.env` al usuario/grupo del proceso PHP, teniendo en cuenta qué usuario ejecutará PHP.
2. Confirmar desde el servidor de base cuál es la IP de origen que observa MariaDB. En el servidor web, `ip route get IP_PRIVADA_DB` puede mostrar `src`; firewall y cuenta MariaDB deben limitarse a ese origen. Probar el puerto TCP 3306, no solo ping.
3. Corregir `DB_HOST`, `DB_USER` y `DB_PASSWORD` en `.env`; no compartir esos valores. Repetir `SELECT 1` con `src/bootstrap.php`. El usuario de runtime debe tener privilegios mínimos; no usar la cuenta administrativa para la app.
4. Respaldar `cibv_app`, verificar si las columnas ya existen y aplicar manualmente `database/migrations/001_patient_auth.sql` con una cuenta autorizada para DDL.
5. Configurar un SMTP de prueba/Mailpit y completar `MAIL_*` en `.env`.
6. Iniciar desde el proyecto: `php -S 127.0.0.1:8000 -t public public/router.php`. Abrir `/patient/login`; el personal entra en `/staff/login`. En VS Code remoto, reenviar el puerto 8000.

## Manejo de secretos

`.env` no debe copiarse al handoff, imprimirse en logs ni subirse a Git. No pedir al usuario sus contraseñas. `APP_KEY` debe ser aleatoria y conservarse privada. Las cuentas de personal son provisionadas por administradores; no existe registro público de roles privilegiados.