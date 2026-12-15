<?php
declare(strict_types=1);

use Panasalud\AuthService;
use Panasalud\Database;
use Panasalud\Mailer;
use Panasalud\Security;
use Panasalud\AdminService;
use Panasalud\Audit;

require dirname(__DIR__) . '/src/bootstrap.php';

function post_value(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}

function post_raw_value(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

function app_path(string $path): string
{
    return rtrim(app_env('APP_BASE_PATH', '') ?? '', '/') . $path;
}

function send_challenge(array $challenge): void
{
    $_SESSION['pending_auth'] = [
        'user_id' => $challenge['user_id'],
        'challenge_id' => $challenge['challenge_id'],
        'purpose' => $challenge['purpose'],
    ];
    try {
        Mailer::sendCode($challenge['email'],$challenge['display_name'],$challenge['code'],$challenge['purpose'],$challenge['username']??null);
    } catch (Throwable $e) {
        error_log('Panasalud mail delivery failed: '.get_class($e));
        http_response_code(503);
        render_page('verify',['title'=>'Verificación pendiente','purpose'=>$challenge['purpose'],'message'=>'No se pudo enviar el correo. Conservamos la cuenta pendiente. Solicita otro código cuando el servicio esté disponible.']);
    }
    redirect_to(verify_path());
}

function signed_in_user(?string $requiredRole = null): ?array
{
    $user = AuthService::currentUser();
    if ($requiredRole !== null && APP_PORTAL !== $requiredRole) return null;
    if (!$user) {
        return null;
    }
    if ($requiredRole === 'staff' && (($_SESSION['auth']['portal'] ?? '') !== 'staff' || array_intersect(STAFF_ROLES, $user['roles']) === [])) {
        return null;
    }
    if ($requiredRole === 'patient' && (($_SESSION['auth']['portal'] ?? '') !== 'patient' || !in_array(PATIENT_ROLE, $user['roles'], true))) {
        return null;
    }
    return $user;
}

function render_login(string $type, ?string $message = null, ?int $lockedUntil = null, string $identifier = ''): never
{
    http_response_code($lockedUntil ? 429 : ($message ? 401 : 200));
    render_page($type === 'staff' ? 'login_staff' : 'login_patient', [
        'title' => $type === 'staff' ? 'Acceso de personal' : 'Acceso de pacientes',
        'message' => $message,
        'lockedIdentifier' => $lockedUntil ? $identifier : null,
        'lockedUntilLocal' => $lockedUntil
            ? (new DateTimeImmutable('@'.$lockedUntil))->setTimezone(new DateTimeZone('America/Panama'))->format('d/m/Y \a \l\a\s H:i')
            : null,
    ]);
    exit;
}

function establish_session(array $user, string $purpose): never
{
    if (($purpose === 'STAFF_LOGIN') !== (APP_PORTAL === 'staff')) { http_response_code(403); render_page('error',['message'=>'El PIN pertenece a otro acceso.']); }
    if ($purpose === 'STAFF_LOGIN' && array_intersect(STAFF_ROLES, $user['roles']) === []) {
        AuthService::logout();
        redirect_to('/staff/login');
    }
    if ($purpose !== 'STAFF_LOGIN' && !in_array(PATIENT_ROLE, $user['roles'], true)) {
        AuthService::logout();
        redirect_to('/patient/login');
    }
    AuthService::login($user);
    $_SESSION['auth']['portal'] = $purpose === 'STAFF_LOGIN' ? 'staff' : 'patient';
    redirect_to($purpose === 'STAFF_LOGIN' ? '/staff/home' : '/patient/home');
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = rtrim(app_env('APP_BASE_PATH', '') ?? '', '/');
if ($basePath !== '' && str_starts_with($requestPath, $basePath)) {
    $requestPath = substr($requestPath, strlen($basePath)) ?: '/';
}

try {
    \Panasalud\OperationController::dispatch($method, $requestPath);
    \Panasalud\AppointmentController::dispatch($method, $requestPath);
    \Panasalud\ModuleController::dispatch($method, $requestPath);
    if ($method === 'GET' && $requestPath === '/access') {
        render_page('access', ['title'=>'Acceder a PanaSalud','widePage'=>true]);
    }
    if ($method === 'GET' && $requestPath === '/') {
        $centers = Database::connection()->query('SELECT code,name FROM centers WHERE active=1 ORDER BY name')->fetchAll();
        render_page('home', ['title'=>'Bienvenido a PanaSalud','centers'=>$centers,'widePage'=>true]);
    }

    if ($method === 'GET' && $requestPath === '/patient/login') {
        render_page('login_patient', ['title' => 'Acceso de pacientes']);
    }

    if ($method === 'GET' && $requestPath === '/staff/login') {
        render_page('login_staff', ['title' => 'Acceso de personal']);
    }

    if ($method === 'GET' && $requestPath === '/patient/register') {
        render_page('register', ['title' => 'Crear cuenta de paciente']);
    }

    if ($method === 'POST' && in_array($requestPath, ['/patient/login', '/staff/login'], true)) {
        require_csrf();
        unset($_SESSION['pending_auth']);
        unset($_SESSION['auth']);
        session_regenerate_id(true);
        $staff = $requestPath === '/staff/login';
        $identifier = post_value($staff ? 'identifier' : 'email');
        $password = post_raw_value('password');
        $challenge = AuthService::beginLogin($identifier, $password, $staff);
        if (isset($challenge['locked_until'])) {
            render_login($staff ? 'staff' : 'patient', null, $challenge['locked_until'], $identifier);
        }
        if (!$challenge) {
            render_login($staff ? 'staff' : 'patient', 'No se pudo iniciar sesión. Revisa los datos o inténtalo más tarde.');
        }
        send_challenge($challenge);
    }

    if ($method === 'POST' && $requestPath === '/patient/register') {
        require_csrf();
        $password = post_raw_value('password');
        $confirm = post_raw_value('password_confirm');
        $registration = [];
        foreach (['first_names','last_names','document_type','issuing_country','document_number','birth_date','email','email_confirm','phone'] as $field) {
            $registration[$field] = post_value($field);
        }
        if ($password !== $confirm) {
            render_page('register', [
                'title' => 'Crear cuenta de paciente',
                'errors' => ['Las contraseñas no coinciden.'],
                'values' => $registration,
            ]);
        }
        $registration['password']=$password;
        $registration['password_confirm']=$confirm;
        foreach (['role','roles','rol','role_id','rol_id','user_roles','active','must_change_password','is_admin'] as $forbidden) {
            if (array_key_exists($forbidden,$_POST)) $registration[$forbidden]=true;
        }
        $result = AuthService::registerPatient($registration);
        if (isset($result['errors'])) {
            render_page('register', [
                'title' => 'Crear cuenta de paciente',
                'errors' => $result['errors'],
                'values' => array_intersect_key($registration, array_flip([
                    'first_names','last_names','document_type','issuing_country','document_number',
                    'birth_date','email','email_confirm','phone',
                ])),
            ]);
        }
        unset($_SESSION['pending_auth']);
        send_challenge($result);
    }

    if ($method === 'GET' && $requestPath === verify_path()) {
        if (empty($_SESSION['pending_auth'])) {
            redirect_to(login_path());
        }
        render_page('verify', [
            'title' => 'Verificación de seguridad',
            'purpose' => $_SESSION['pending_auth']['purpose'],
            'message' => null,
        ]);
    }

    if ($method === 'POST' && $requestPath === verify_path()) {
        require_csrf();
        $pending = $_SESSION['pending_auth'] ?? null;
        $code = post_value('code');
        if (!is_array($pending)) {
            render_page('verify', ['title' => 'Verificación de seguridad', 'purpose' => '', 'message' => 'El código no es válido o venció.']);
        }
        if (!preg_match('/^\d{6}$/', $code)) {
            render_page('verify', ['title' => 'Verificación de seguridad', 'purpose' => $pending['purpose'], 'message' => 'PIN incorrecto. Revísalo e inténtalo de nuevo.']);
        }
        $user = AuthService::verifyChallenge(
            (int) $pending['user_id'],
            (int) $pending['challenge_id'],
            (string) $pending['purpose'],
            $code
        );
        if (($user['error'] ?? null) === 'wrong_code') {
            render_page('verify', [
                'title' => 'Verificación de seguridad',
                'purpose' => $pending['purpose'],
                'message' => 'PIN incorrecto. Revísalo e inténtalo de nuevo.',
            ]);
        }
        if (!$user || isset($user['error'])) {
            render_page('verify', [
                'title' => 'Verificación de seguridad',
                'purpose' => $pending['purpose'],
                'message' => 'El código no es válido o venció. Solicita uno nuevo e inténtalo otra vez.',
            ]);
        }
        establish_session($user, (string) $pending['purpose'] === 'STAFF_LOGIN' ? 'STAFF_LOGIN' : 'PATIENT_LOGIN');
    }

    if ($method === 'POST' && $requestPath === '/patient/resend') {
        require_csrf();
        unset($_SESSION['pending_auth']);
        $challenge = AuthService::beginResendVerification(post_value('email'));
        if ($challenge) {
            $_SESSION['pending_auth'] = [
                'user_id' => $challenge['user_id'],
                'challenge_id' => $challenge['challenge_id'],
                'purpose' => $challenge['purpose'],
            ];
            try {
                Mailer::sendCode($challenge['email'], $challenge['display_name'], $challenge['code'], $challenge['purpose']);
            } catch (Throwable $error) {
                error_log('Panasalud mail delivery failed.');
            }
        } else {
            $_SESSION['pending_auth'] = [
                'user_id' => 0,
                'challenge_id' => 0,
                'purpose' => 'EMAIL_VERIFY',
            ];
        }
        render_page('verify', [
            'title' => 'Verificación de seguridad',
            'purpose' => 'EMAIL_VERIFY',
            'message' => 'Si la cuenta requiere verificación, se enviará un código al correo registrado.',
        ]);
    }

    if ($method === 'GET' && $requestPath === '/patient/forgot') {
        render_page('forgot', ['title' => 'Recuperar contraseña']);
    }

    if ($method === 'POST' && $requestPath === '/patient/forgot') {
        require_csrf();
        unset($_SESSION['pending_auth']);
        $challenge = AuthService::beginPasswordReset(post_value('email'));
        if ($challenge) {
            try {
                Mailer::sendCode($challenge['email'], $challenge['display_name'], $challenge['code'], $challenge['purpose']);
                $_SESSION['pending_auth'] = [
                    'user_id' => $challenge['user_id'],
                    'challenge_id' => $challenge['challenge_id'],
                    'purpose' => $challenge['purpose'],
                ];
            } catch (Throwable $error) {
                error_log('Panasalud mail delivery failed.');
            }
        }
        render_page('reset', [
            'title' => 'Restablecer contraseña',
            'message' => 'Si existe una cuenta activa con ese correo, recibirás un código de recuperación.',
            'resetResult' => null,
        ]);
    }

    if ($method === 'POST' && $requestPath === '/patient/reset') {
        require_csrf();
        $pending = $_SESSION['pending_auth'] ?? null;
        $password = post_raw_value('password');
        $confirm = post_raw_value('password_confirm');
        $errors = Security::passwordErrors($password);
        if ($password !== $confirm) {
            $errors[] = 'Las contraseñas no coinciden.';
        }
        if ($errors !== []) {
            render_page('reset', ['title' => 'Restablecer contraseña', 'message' => null, 'resetResult' => implode(' ', $errors)]);
        }
        if (!is_array($pending) || $pending['purpose'] !== 'PASSWORD_RESET') {
            render_page('reset', ['title' => 'Restablecer contraseña', 'message' => null, 'resetResult' => 'El código no es válido o venció.']);
        }
        $user = AuthService::verifyChallenge(
            (int) $pending['user_id'],
            (int) $pending['challenge_id'],
            'PASSWORD_RESET',
            post_value('code'),
            $password
        );
        if (($user['error'] ?? null) === 'password_reused') {
            render_page('reset', [
                'title' => 'Restablecer contraseña',
                'message' => null,
                'resetResult' => 'No puedes reutilizar tu contraseña actual ni la inmediatamente anterior. Elige otra contraseña.',
            ]);
        }
        if (($user['error'] ?? null) === 'wrong_code') {
            render_page('reset', ['title' => 'Restablecer contraseña', 'message' => null, 'resetResult' => 'PIN incorrecto. Revísalo e inténtalo de nuevo.']);
        }
        unset($_SESSION['pending_auth']);
        render_page('reset', [
            'title' => 'Restablecer contraseña',
            'message' => null,
            'resetResult' => $user && !isset($user['error']) ? 'Contraseña actualizada. Ya puedes iniciar sesión.' : 'El código no es válido o venció. Solicita uno nuevo.',
        ]);
    }

    if ($method === 'GET' && $requestPath === '/patient/home') {
        $user = signed_in_user('patient');
        if (!$user) {
            redirect_to('/patient/login');
        }
        if ((int)$user['must_change_password'] === 1) render_page('change_password',['title'=>'Actualizar contraseña','message'=>null,'authSession'=>true]);
        render_page('dashboard_patient', [
            'title' => 'Portal de pacientes',
            'displayName' => $user['display_name'],
            'moduleLinks' => (new \Panasalud\AccessPolicy($user))->navigation(),
            'authSession' => true,
        ]);
    }

    // APP-01 · Revisión de personal
    // La ruta separa la revisión por Dirección de las solicitudes enviadas por APP_ADMIN. La
    // política y el servicio comprueban el centro y la decisión.
    if (in_array($method,['GET','POST'],true) && $requestPath === '/staff/user-requests') {
        $user = signed_in_user('staff');
        if (!$user) redirect_to('/staff/login');
        if ((int)$user['must_change_password'] === 1) redirect_to('/staff/home');
        $policy = new \Panasalud\AccessPolicy($user);
        if (!$policy->allows('staff.request.review')) {
            http_response_code(403);
            render_page('error',['title'=>'Acceso denegado',
                'message'=>'Tu cuenta no puede revisar solicitudes de personal.','authSession'=>true]);
        }
        $errors = [];
        if ($method === 'POST') {
            require_csrf();
            $id = filter_var(post_value('request_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $result = AdminService::decide($user,$policy,$id ?: 0,post_value('decision'),post_value('reason'));
            if (isset($result['decided_id'])) redirect_to('/staff/user-requests?done=1');
            $errors = $result['errors'];
            http_response_code(422);
        }
        render_page('staff_user_requests',[
            'title'=>'Solicitudes de personal','authSession'=>true,'widePage'=>true,
            'requests'=>AdminService::reviewQueue($policy),'actorId'=>$policy->userId(),
            'errors'=>$errors,'done'=>isset($_GET['done']),
        ]);
    }

    // APP-02 · Solicitud de personal
    // Este panel recibe las solicitudes de alta, edición y asignación. El envío deja una
    // solicitud pendiente para Dirección. El desbloqueo de cuentas tiene un flujo separado.
    if (in_array($method,['GET','POST'],true) && $requestPath === '/staff/users') {
        $user = signed_in_user('staff');
        if (!$user) redirect_to('/staff/login');
        if ((int)$user['must_change_password'] === 1) redirect_to('/staff/home');
        if (!AdminService::authorized($user)) {
            Audit::record(Database::connection(),(int)$user['id'],'ADMIN_ACCESS','usuarios',null,'DENIED');
            http_response_code(403);
            render_page('error',['title'=>'Acceso denegado','message'=>'Tu cuenta no está autorizada para administrar usuarios.','authSession'=>true]);
        }
        $errors=[];
        if ($method === 'POST') {
            require_csrf();
            $action=post_value('action') ?: 'create';
            if ($action === 'unlock') {
                $id=filter_var(post_value('user_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
                $result=AdminService::unlock($user,$id ?: 0,post_value('reason'),post_value('confirm')==='1');
                if (isset($result['unlocked_id'])) redirect_to('/staff/users?unlocked=1');
                $errors=$result['errors'];http_response_code(422);
            } elseif ($action === 'assignment') {
                $in=[];
                foreach (['origin','destination_center','destination_role','assignment_action',
                    'assignment_license','assignment_specialty','reason'] as $field) $in[$field]=post_value($field);
                $result=AdminService::requestAssignment($user,$in);
                if (isset($result['request_id'])) redirect_to('/staff/users?requested=1');
                $errors=$result['errors'];http_response_code(422);
            } elseif ($action === 'edit_name') {
                $center = (int)filter_var(post_value('center_id'), FILTER_VALIDATE_INT,
                    ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
                $target = (int)filter_var(post_value('user_id'), FILTER_VALIDATE_INT,
                    ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
                $result = AdminService::requestDisplayName(
                    $user, $center, $target, post_value('display_name'), post_value('reason')
                );
                if (isset($result['request_id'])) redirect_to('/staff/users?requested=1');
                $errors=$result['errors'];http_response_code(422);
            } elseif ($action === 'create' && !in_array($_POST['link_existing'] ?? '', ['', '0'], true)) {
                $errors=['El alta de personal requiere una ficha sin cuenta previa.'];
                http_response_code(422);
            } elseif ($action === 'create') {
            $in=[];
            foreach (['username','email','center_id','specialty_id','license_code','first_names','last_names','document_type','issuing_country','document_number','birth_date','phone','reason'] as $f) $in[$f]=post_value($f);
            $in['password']=post_raw_value('password'); $in['password_confirm']=post_raw_value('password_confirm');
            $in['roles']=$_POST['roles']??[]; $in['link_existing']=post_value('link_existing');
            $result=AdminService::create($user,$in);
            if (isset($result['request_id'])) redirect_to('/staff/users?requested=1');
            $errors=$result['errors']; http_response_code(422);
            } else { http_response_code(400);$errors=['Acción no válida.']; }
        }
        $pdo=Database::connection();
        render_page('admin_users',[
            'title'=>'Administración de usuarios','authSession'=>true,'widePage'=>true,
            'users'=>AdminService::listUsers($user),'errors'=>$errors,
            'requested'=>isset($_GET['requested']),'unlocked'=>isset($_GET['unlocked']),'actorId'=>(int)$user['id'],
            'centers'=>AdminService::listCenters($user),
            'assignmentSources'=>AdminService::assignmentSources($user),
            'assignmentCenters'=>$pdo->query('SELECT id,name FROM centers WHERE active=1 ORDER BY name')->fetchAll(),
            'specialties'=>$pdo->query('SELECT id,name FROM specialties WHERE active=1 ORDER BY name')->fetchAll(),
        ]);
    }

    if ($method === 'GET' && $requestPath === '/staff/home') {
        $user = signed_in_user('staff');
        if (!$user) {
            redirect_to('/staff/login');
        }
        if ((int) $user['must_change_password'] === 1) {
            render_page('change_password', ['title' => 'Actualizar contraseña', 'message' => null, 'authSession' => true]);
        }
        $permissions = Database::connection()->prepare(
            'SELECT DISTINCT v.module_name, v.permission_code, p.description, v.scope, v.role_code, c.name AS center_name
             FROM v_user_permissions AS v
             JOIN permissions AS p ON p.id = v.permission_id
             LEFT JOIN centers c ON c.id=v.center_id
             WHERE v.user_id = :id AND v.role_code <> \'PATIENT\' ORDER BY v.module_name, v.permission_code'
        );
        $permissions->execute(['id' => $user['id']]);
        render_page('dashboard_staff', [
            'title' => 'Portal del personal',
            'displayName' => $user['display_name'],
            'roles' => array_values(array_intersect(STAFF_ROLES, $user['roles'])),
            'canManageUsers' => AdminService::authorized($user),
            'moduleLinks' => (new \Panasalud\AccessPolicy($user))->navigation(),
            'permissions' => $permissions->fetchAll(),
            'authSession' => true,
        ]);
    }

    if ($method === 'POST' && in_array($requestPath,['/staff/password','/patient/password'],true)) {
        require_csrf();
        $user = signed_in_user(APP_PORTAL);
        if (!$user || (int) $user['must_change_password'] !== 1) {
            redirect_to('/'.APP_PORTAL.'/home');
        }
        $password = post_raw_value('password');
        $confirm = post_raw_value('password_confirm');
        $errors = Security::passwordErrors($password);
        if ($password !== $confirm) {
            $errors[] = 'Las contraseñas no coinciden.';
        }
        if ($errors !== []) {
            render_page('change_password', ['title' => 'Actualizar contraseña', 'message' => implode(' ', $errors), 'authSession' => true]);
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        $oldHashQuery = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id=? AND active=1 FOR UPDATE');
        $oldHashQuery->execute([$user['id']]);
        $oldHash = $oldHashQuery->fetchColumn();
        if ($oldHash === false) {
            $pdo->rollBack();
            redirect_to('/'.APP_PORTAL.'/login');
        }
        if (AuthService::passwordMatchesHistory($pdo, (int) $user['id'], $password, (string) $oldHash)) {
            $pdo->rollBack();
            render_page('change_password',['title'=>'Actualizar contraseña','message'=>'No puedes reutilizar tu contraseña actual ni la inmediatamente anterior. Elige otra contraseña.','authSession'=>true]);
        }
        AuthService::rememberPreviousPassword($pdo, (int) $user['id'], (string) $oldHash);
        $update = $pdo->prepare(
              'UPDATE usuarios SET password_hash = :hash, password_changed_at = NOW(), must_change_password = 0,
               auth_version = auth_version + 1
             WHERE id = :id AND active = 1'
        );
        $update->execute(['hash' => Security::passwordHash($password), 'id' => $user['id']]);
        $version = $pdo->prepare('SELECT auth_version FROM usuarios WHERE id = :id');
        $version->execute(['id' => $user['id']]);
        $authVersion = (int) $version->fetchColumn();
        $pdo->commit();
        $_SESSION['auth']['auth_version'] = $authVersion;
        session_regenerate_id(true);
        Audit::record($pdo,(int)$user['id'],'PASSWORD_CHANGE','usuarios',(string)$user['id']);
        redirect_to('/'.APP_PORTAL.'/home');
    }

    if ($method === 'POST' && $requestPath === keepalive_path() && APP_PORTAL !== 'public') {
        // Renueva la inactividad del servidor mientras el usuario interactúa con la página.
        require_csrf();
        http_response_code(signed_in_user(APP_PORTAL) ? 204 : 401);
        exit;
    }

    if ($method === 'POST' && $requestPath === logout_path() && APP_PORTAL !== 'public') {
        // Sin sesión autenticada no hay nada que proteger: otra pestaña pudo haber cerrado ya la sesión.
        if (isset($_SESSION['auth'])) require_csrf();
        AuthService::logout();
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch') {
            http_response_code(204);
            exit;
        }
        redirect_to(login_path());
    }

    http_response_code(404);
    render_page('error', ['title' => 'Página no encontrada', 'message' => 'No se encontró la página solicitada.']);
} catch (PDOException $error) {
    $reference = bin2hex(random_bytes(4));
    error_log(
    'Panasalud database failure [' . $reference . ']'
    . ' SQLSTATE=' . ($error->errorInfo[0] ?? $error->getCode())
    . ' MARIADB_ERROR=' . (int)($error->errorInfo[1] ?? 0)
    . ' DETAIL=' . (in_array((int)($error->errorInfo[1] ?? 0), [1142, 1143], true)
        ? str_replace(["\r", "\n"], ' ', (string)($error->errorInfo[2] ?? ''))
        : 'omitido')
);
    http_response_code(500);
    render_page('error', ['title' => 'Servicio no disponible', 'message' => 'No se pudo completar la solicitud. Inténtalo más tarde.', 'reference' => $reference]);
} catch (Throwable $error) {
    $reference = bin2hex(random_bytes(4));
    error_log('Panasalud application failure [' . $reference . '] ' . get_class($error) . '.');
    http_response_code(500);
    render_page('error', ['title' => 'Servicio no disponible', 'message' => 'No se pudo completar la solicitud. Inténtalo más tarde.', 'reference' => $reference]);
}