<?php
declare(strict_types=1);

use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
date_default_timezone_set('UTC');

const PATIENT_ROLE = 'PATIENT';
const STAFF_ROLES = ['APP_ADMIN', 'CENTER_ADMIN', 'DIRECTOR', 'DOCTOR', 'SECRETARY'];
// La sesión se cierra tras 20 min de inactividad; 8 h es solo el límite de seguridad original.
const SESSION_IDLE_SECONDS = 1200;
const SESSION_MAX_SECONDS = 28800;

$portalPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$portalBase = rtrim(app_env('APP_BASE_PATH','') ?? '', '/');
if ($portalBase !== '' && ($portalPath === $portalBase || str_starts_with($portalPath,$portalBase.'/'))) $portalPath=substr($portalPath,strlen($portalBase)) ?: '/';
define('APP_PORTAL', preg_match('#^/staff(?:/|$)#',$portalPath) ? 'staff' : (preg_match('#^/patient(?:/|$)#',$portalPath) ? 'patient' : 'public'));

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('panasalud_v2_'.APP_PORTAL);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $portalBase . (APP_PORTAL === 'public' ? '/' : '/'.APP_PORTAL),
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    if (isset($_SESSION['_portal']) && $_SESSION['_portal'] !== APP_PORTAL) {
        session_abort(); http_response_code(403); exit('Sesión de otro portal rechazada.');
    }
    $_SESSION['_portal']=APP_PORTAL;
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data:; style-src 'self'; script-src 'self'");
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

function app_env(string $name, ?string $default = null): ?string
{
    $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
    return $value === false || $value === null || $value === '' ? $default : (string) $value;
}

function login_path(): string { return APP_PORTAL === 'staff' ? '/staff/login' : '/patient/login'; }
function verify_path(): string { return APP_PORTAL === 'staff' ? '/staff/verify' : '/patient/verify'; }
function logout_path(): string { return APP_PORTAL === 'staff' ? '/staff/logout' : '/patient/logout'; }
function keepalive_path(): string { return APP_PORTAL === 'staff' ? '/staff/keepalive' : '/patient/keepalive'; }

function app_key(): string
{
    $key = app_env('APP_KEY', '');
    if (strlen($key) < 32 || str_starts_with($key, 'REEMPLAZAR_')) {
        throw new RuntimeException('APP_KEY is not configured.');
    }
    return $key;
}

function e(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

// WEB-01 · Protección de formularios
// Compara el token recibido con el de la sesión antes de continuar con una operación que lo
// exige. La autorización de la cuenta se comprueba por separado.
function require_csrf(): void
{
    $submitted = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_csrf'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(419);
        render_page('error', ['message' => 'La solicitud venció.']);
        exit;
    }
}

function render_page(string $view, array $data = []): never
{
    extract($data, EXTR_SKIP);
    $csrf = csrf_token();
    $basePath = rtrim(app_env('APP_BASE_PATH', '') ?? '', '/');
    $title = $title ?? 'Panasalud';
    $authSession = $authSession ?? false;
    ob_start();
    require dirname(__DIR__) . '/templates/' . $view . '.php';
    $content = ob_get_clean();
    require dirname(__DIR__) . '/templates/layout.php';
    exit;
}

function redirect_to(string $path): never
{
    $base = rtrim(app_env('APP_BASE_PATH', '') ?? '', '/');
    header('Location: ' . $base . $path, true, 303);
    exit;
}