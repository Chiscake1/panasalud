<?php
declare(strict_types=1);

namespace Panasalud;

use DateTimeImmutable;
use PDO;
use Throwable;

final class AuthService
{
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    // Señuelo generado fuera de las peticiones; no pertenece a una cuenta.
    private const DUMMY_HASH_ARGON2ID = '$argon2id$v=19$m=65536,t=4,p=1$ZGVybkwycnA3VWMzckVKNg$yeSjOEB1frkgimhjTXOWRRTttYiBiGyxGx3PkuZQTWY';
    private const REGISTRATION_FAILED = 'No se pudo completar el registro con esos datos. Revisa la información o, si ya tienes una cuenta, inicia sesión o recupera tu contraseña.';

    // AUTH-01 · Contraseña y verificación por correo
    // Identifica al usuario según el portal, verifica su contraseña y aplica los límites de
    // intentos. Al superar esta etapa genera el desafío de correo que precede a la sesión.
    public static function beginLogin(string $identifier, string $password, bool $staff): ?array
    {
        $pdo = Database::connection();
        $identifier = trim($identifier);
        $oversized = strlen($identifier) > 254 || strlen($password) > 1024;
        $identifier = Security::normalizedIdentifier($oversized ? substr($identifier, 0, 254) : $identifier);
        $identifierDigest = Security::identifierDigest($identifier);
        $ipDigest = Security::ipDigest();

        if ($oversized) {
            Security::recordLoginAttempt($pdo, $identifierDigest, $ipDigest, false);
            return null;
        }

        $rolePredicate = $staff
            ? "r.code IN ('APP_ADMIN', 'CENTER_ADMIN', 'DIRECTOR', 'DOCTOR', 'SECRETARY')"
            : "r.code = 'PATIENT'";
        $identifierPredicate = $staff ? 'u.usuario = :identifier' : 'u.email = :identifier';
        $statement = $pdo->prepare(
            "SELECT u.* FROM usuarios AS u
             WHERE {$identifierPredicate}
               AND EXISTS (
                   SELECT 1 FROM user_roles AS ur
                   INNER JOIN roles AS r ON r.id = ur.role_id
                   WHERE ur.user_id = u.id AND {$rolePredicate}
               )
             LIMIT 1"
        );
        $statement->execute(['identifier' => $identifier]);
        $user = $statement->fetch() ?: null;

        // Verificar fuera del bloqueo de fila; revalidar hash, versión y rol bajo bloqueo.
        $hash = $user['password_hash'] ?? (
            defined('PASSWORD_ARGON2ID')
                ? self::DUMMY_HASH_ARGON2ID
                : self::DUMMY_HASH
        );
        $passwordMatches = password_verify($password, $hash);
        if (!$user) {
            $lockedUntil = self::identifierLockedUntil($pdo, $identifierDigest);
            if ($lockedUntil > time()) return ['locked_until' => $lockedUntil];
            if (!Security::isThrottled($pdo, $identifierDigest, $ipDigest)) {
                Security::recordLoginAttempt($pdo, $identifierDigest, $ipDigest, false);
                $lockedUntil = self::identifierLockedUntil($pdo, $identifierDigest);
                if ($lockedUntil > time()) return ['locked_until' => $lockedUntil];
            }
            return null;
        }
        $pdo->beginTransaction();
        try {
            $currentQuery = $pdo->prepare(
                "SELECT u.* FROM usuarios u WHERE u.id=? AND EXISTS (
                    SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
                    WHERE ur.user_id=u.id AND {$rolePredicate}) FOR UPDATE"
            );
            $currentQuery->execute([$user['id']]);
            $current = $currentQuery->fetch();
            if (!$current || (int)$current['auth_version'] !== (int)$user['auth_version']
                || !hash_equals((string)$current['password_hash'], (string)$hash)) {
                $pdo->rollBack(); return null;
            }
            // Una cuenta bloqueada responde con la hora de desbloqueo y no evalúa ni registra el intento.
            $lockQuery=$pdo->prepare('SELECT IF(locked_until>NOW(),UNIX_TIMESTAMP(locked_until),0) FROM usuarios WHERE id=?');
            $lockQuery->execute([$current['id']]);
            $lockedUntil=(int)$lockQuery->fetchColumn();
            if ($lockedUntil > 0) { $pdo->rollBack(); return ['locked_until'=>$lockedUntil]; }
            if (Security::isThrottled($pdo, $identifierDigest, $ipDigest, (int)$current['id'])) {
                $pdo->rollBack(); return null;
            }
            $hasEmail=filter_var((string)$current['email'], FILTER_VALIDATE_EMAIL);
            if ((int)$current['active'] !== 1 || !$passwordMatches || !$hasEmail) {
                Security::recordLoginAttempt($pdo,$identifierDigest,$ipDigest,false);
                // También cuentan las cuentas sin verificar: un identificador inexistente se bloquea
                // igual, así que no hacerlo revelaría las cuentas pendientes.
                if (!$passwordMatches) {
                    // Cada tres fallos: 1, 2, 4, 8, 16, 24 horas. No extender durante el bloqueo.
                    $q=$pdo->prepare(
                        'UPDATE usuarios SET locked_until=IF(failed_login_attempts>=65534 OR (failed_login_attempts+1)%3=0,
                         DATE_ADD(NOW(),INTERVAL LEAST(60*POW(2,LEAST((failed_login_attempts+1) DIV 3-1,5)),1440) MINUTE),locked_until),
                         failed_login_attempts=LEAST(failed_login_attempts+1,65535) WHERE id=?'
                    );
                    $q->execute([$current['id']]);
                    $lockQuery->execute([$current['id']]);
                    $lockedUntil=(int)$lockQuery->fetchColumn();
                }
                $pdo->commit();
                return $lockedUntil > 0 ? ['locked_until'=>$lockedUntil] : null;
            }
            $purpose=$staff?'STAFF_LOGIN':'PATIENT_LOGIN';
            $challenge=self::createChallenge($pdo,(int)$current['id'],$purpose);
            if (!$challenge) { $pdo->rollBack(); return null; }
            if (password_needs_rehash($hash,defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT)) {
                $q=$pdo->prepare('UPDATE usuarios SET password_hash=? WHERE id=?');
                $q->execute([Security::passwordHash($password),$current['id']]);
            }
            Security::recordLoginAttempt($pdo,$identifierDigest,$ipDigest,true);
            // El contador de cuenta se reinicia únicamente tras validar el PIN.
            $pdo->commit();
            return $challenge+['user_id'=>(int)$current['id'],'purpose'=>$purpose,
                'email'=>(string)$current['email'],'display_name'=>(string)$current['display_name'],'username'=>(string)$current['usuario']];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /**
     * Identificadores sin cuenta siguen la misma escala que usuarios.locked_until, calculada desde
     * login_attempts, para que el mensaje de bloqueo no revele si la cuenta existe.
     */
    private static function identifierLockedUntil(PDO $pdo, string $identifierDigest): int
    {
        $q = $pdo->prepare(
            'SELECT COUNT(*) AS failures, UNIX_TIMESTAMP(MAX(occurred_at)) AS last_failure
             FROM login_attempts WHERE identifier_entered = ? AND success = 0'
        );
        $q->execute([$identifierDigest]);
        $row = $q->fetch() ?: [];
        $failures = (int) ($row['failures'] ?? 0);
        if ($failures === 0 || $failures % 3 !== 0) return 0;
        $minutes = min(60 * 2 ** min(intdiv($failures, 3) - 1, 5), 1440);
        return (int) $row['last_failure'] + $minutes * 60;
    }

    public static function registerPatient(array $input): array
    {
        $data = RegistryService::validateInput($input);
        if (isset($data['errors'])) return $data;
        $pdo = Database::connection();
        // Seguridad: limitar registros fallidos por IP evita usar el registro para consultar el padrón.
        $ipDigest = Security::ipDigest();
        if (Security::isRegistrationBlocked($pdo, $ipDigest)) {
            return ['errors' => ['Demasiados intentos fallidos desde tu conexión. Inténtalo de nuevo en 2 horas.']];
        }
        try {
            $pdo->beginTransaction();
            $record = RegistryService::findForRegistration($pdo, $data);
            if (!$record) {
                // Personal existente: comprobar identidad y credenciales de la misma cuenta.
                $person=RegistryService::findForStaff($pdo,$data);
                $existing=null;
                if ($person && $person['claimed_user_id'] !== null) {
                    $q=$pdo->prepare("SELECT u.* FROM usuarios u WHERE u.id=? AND u.person_id=?
                        AND u.active=1 AND u.must_change_password=0
                        AND (u.locked_until IS NULL OR u.locked_until<=NOW())
                        AND NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.code='PATIENT')
                        AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.code IN('APP_ADMIN','CENTER_ADMIN','DIRECTOR','DOCTOR','SECRETARY')) FOR UPDATE");
                    $q->execute([$person['claimed_user_id'],$person['id']]);$existing=$q->fetch();
                }
                if (!$existing || strcasecmp((string)$existing['email'],$data['email'])!==0
                    || !password_verify($data['password'],(string)$existing['password_hash'])) {
                    $pdo->rollBack();
                    Security::recordLoginAttempt($pdo,Security::registrationMarker(),$ipDigest,false);
                    return ['errors'=>[self::REGISTRATION_FAILED]];
                }
                if (!self::emailIsExclusive($pdo, (int)$existing['id'])) {
                    $pdo->rollBack();
                    return ['errors'=>[self::REGISTRATION_FAILED]];
                }
                // EMAIL_VERIFY es emitido aquí sólo después de verificar la contraseña actual.
                // Todavía no se añade PATIENT ni se modifica la contraseña o el correo.
                $challenge=self::createChallenge($pdo,(int)$existing['id'],'EMAIL_VERIFY');
                if (!$challenge) { $pdo->rollBack();return ['errors'=>['No se pudo iniciar el registro. Inténtalo más tarde.']]; }
                Audit::record($pdo,(int)$existing['id'],'PATIENT_ENROLL_REQUEST','usuarios',(string)$existing['id']);
                $pdo->commit();
                return $challenge+['user_id'=>(int)$existing['id'],'purpose'=>'EMAIL_VERIFY',
                    'email'=>(string)$existing['email'],'display_name'=>(string)$existing['display_name']];
            }
            $q = $pdo->prepare('INSERT INTO usuarios(usuario,password_hash,display_name,email,person_id,active,must_change_password,password_changed_at) VALUES(?,?,?,?,?,0,0,NOW())');
            $q->execute(['PAT-'.strtoupper(bin2hex(random_bytes(16))), Security::passwordHash($data['password']), $data['display_name'], $data['email'], $record['id']]);
            $id = (int)$pdo->lastInsertId();
            $role = $pdo->query("SELECT id FROM roles WHERE code='PATIENT'")->fetchColumn();
            if (!$role) throw new \RuntimeException('Required role missing.');
            $pdo->prepare('INSERT INTO user_roles(user_id,role_id)VALUES(?,?)')->execute([$id,$role]);
            $pdo->prepare('INSERT INTO patients(user_id,birth_date,identity_number,registry_id,phone)VALUES(?,?,?,?,?)')
                ->execute([$id,$data['birth_date'],$data['document_number'],$record['id'],$data['phone'] ?: null]);
            $pdo->prepare('UPDATE patient_registry SET claimed_user_id=? WHERE id=? AND claimed_user_id IS NULL')->execute([$id,$record['id']]);
            $challenge = self::createChallenge($pdo,$id,'EMAIL_VERIFY');
            if (!$challenge) {
                $pdo->rollBack();
                return ['errors'=>['No se pudo iniciar el registro. Inténtalo más tarde.']];
            }
            Audit::record($pdo,$id,'PATIENT_REGISTER','usuarios',(string)$id);
            $pdo->commit();
            return $challenge + ['user_id'=>$id,'purpose'=>'EMAIL_VERIFY','email'=>$data['email'],'display_name'=>$data['display_name']];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($error instanceof \PDOException && in_array((int)($error->errorInfo[1] ?? 0), [1062,1644], true)) {
                // Seguridad: mismo mensaje que una identidad inválida para no revelar correos registrados.
                Security::recordLoginAttempt($pdo, Security::registrationMarker(), $ipDigest, false);
                return ['errors'=>[self::REGISTRATION_FAILED]];
            }
            throw $error;
        }
    }

    public static function beginResendVerification(string $email): ?array
    {
        $pdo = Database::connection();
        $statement = $pdo->prepare(
            "SELECT u.id, u.email, u.display_name FROM usuarios AS u
             WHERE u.email = :email AND u.active = 0
               AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                           WHERE ur.user_id = u.id AND r.code = 'PATIENT')
             LIMIT 1"
        );
        $statement->execute(['email' => Security::normalizedIdentifier($email)]);
        $user = $statement->fetch();
        if (!$user) {
            return null;
        }
        $challenge = self::createChallenge($pdo, (int) $user['id'], 'EMAIL_VERIFY');
        if (!$challenge) {
            return null;
        }
        return $challenge + [
            'user_id' => (int) $user['id'],
            'purpose' => 'EMAIL_VERIFY',
            'email' => (string) $user['email'],
            'display_name' => (string) $user['display_name'],
        ];
    }

    public static function beginPasswordReset(string $email): ?array
    {
        $pdo = Database::connection();
        $statement = $pdo->prepare(
            "SELECT u.id, u.email, u.display_name FROM usuarios AS u
             WHERE u.email = :email AND u.active = 1
               AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                           WHERE ur.user_id = u.id AND r.code = 'PATIENT')
             LIMIT 1"
        );
        $statement->execute(['email' => Security::normalizedIdentifier($email)]);
        $user = $statement->fetch();
        if (!$user) {
            return null;
        }
        $challenge = self::createChallenge($pdo, (int) $user['id'], 'PASSWORD_RESET');
        if (!$challenge) {
            return null;
        }
        return $challenge + [
            'user_id' => (int) $user['id'],
            'purpose' => 'PASSWORD_RESET',
            'email' => (string) $user['email'],
            'display_name' => (string) $user['display_name'],
        ];
    }

    // AUTH-02 · Validación del PIN
    // Vincula el PIN a cuenta, propósito y versión de autenticación. Comprueba vencimiento e
    // intentos. Consume el desafío dentro de una transacción al validarlo.
    public static function verifyChallenge(int $userId, int $challengeId, string $purpose, string $code, ?string $newPassword = null): ?array
    {
        if ((APP_PORTAL === 'staff' && $purpose !== 'STAFF_LOGIN')
            || (APP_PORTAL === 'patient' && !in_array($purpose,['EMAIL_VERIFY','PATIENT_LOGIN','PASSWORD_RESET'],true))
            || APP_PORTAL === 'public') return null;
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $accountQuery = $pdo->prepare('SELECT id,active,auth_version,locked_until,password_hash,person_id,must_change_password FROM usuarios WHERE id=? FOR UPDATE');
            $accountQuery->execute([$userId]);
            $account = $accountQuery->fetch();
            if (!$account || ($purpose !== 'EMAIL_VERIFY' && (int)$account['active'] !== 1)
                || (!empty($account['locked_until']) && strtotime($account['locked_until']) > time())) {
                $pdo->rollBack(); return null;
            }

            $statement = $pdo->prepare(
                'SELECT id, token_hash, attempts, issued_auth_version FROM auth_email_codes
                 WHERE id = :id AND user_id = :user_id AND purpose = :purpose
                   AND consumed_at IS NULL AND expires_at > NOW() AND attempts < 5
                 FOR UPDATE'
            );
            $statement->execute(['id' => $challengeId, 'user_id' => $userId, 'purpose' => $purpose]);
            $challenge = $statement->fetch();
            $expected = hash_hmac('sha256', $userId . ':' . $purpose . ':' . $code, \app_key());
            $versionMatches = $challenge && (int)$challenge['issued_auth_version'] === (int)$account['auth_version'];
            if (!$versionMatches || !hash_equals((string) ($challenge['token_hash'] ?? ''), $expected)) {
                $attempt = 0;
                if ($challenge) {
                    $attempt = (int) $challenge['attempts'] + 1;
                    $update = $pdo->prepare(
                        'UPDATE auth_email_codes SET attempts = :attempts,
                         consumed_at = IF(:attempts_again >= 5, NOW(), consumed_at) WHERE id = :id'
                    );
                    $update->execute(['attempts' => $attempt, 'attempts_again' => $attempt, 'id' => $challengeId]);
                }
                $pdo->commit();
                // El código sigue vigente: el PIN se escribió mal y aún quedan intentos.
                return $versionMatches && $attempt < 5 ? ['error' => 'wrong_code'] : null;
            }

            if ($purpose === 'PASSWORD_RESET') {
                if ($newPassword === null || Security::passwordErrors($newPassword) !== []) {
                    $pdo->rollBack();
                    return null;
                }
                if (self::passwordMatchesHistory($pdo, $userId, $newPassword, (string) $account['password_hash'])) {
                    $pdo->rollBack();
                    return ['error' => 'password_reused'];
                }
            }

            $consume = $pdo->prepare('UPDATE auth_email_codes SET consumed_at = NOW() WHERE id = :id');
            $consume->execute(['id' => $challengeId]);

            if ($purpose === 'EMAIL_VERIFY' && (int)$account['active'] === 1) {
                $q=$pdo->prepare("SELECT pr.id,pr.birth_date,pr.document_number FROM patient_registry pr
                    WHERE pr.id=? AND pr.claimed_user_id=? AND pr.active=1
                    AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.code IN('APP_ADMIN','CENTER_ADMIN','DIRECTOR','DOCTOR','SECRETARY'))
                    AND NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.code='PATIENT') FOR UPDATE");
                $q->execute([$account['person_id'],$userId,$userId,$userId]);$person=$q->fetch();
                if (!$person || (int)$account['must_change_password']!==0 || !self::emailIsExclusive($pdo, $userId)) { $pdo->rollBack();return null; }
                $role=$pdo->query("SELECT id FROM roles WHERE code='PATIENT'")->fetchColumn();
                if (!$role) throw new \RuntimeException('Required role missing.');
                $pdo->prepare('INSERT INTO user_roles(user_id,role_id) VALUES(?,?)')->execute([$userId,$role]);
                $pdo->prepare('INSERT INTO patients(user_id,birth_date,identity_number,registry_id) VALUES(?,?,?,?)')
                    ->execute([$userId,$person['birth_date'],$person['document_number'],$person['id']]);
                $pdo->prepare('UPDATE usuarios SET auth_version=auth_version+1,last_login_at=NOW(),failed_login_attempts=0,locked_until=NULL WHERE id=?')->execute([$userId]);
                Audit::record($pdo,$userId,'PATIENT_ENROLL','usuarios',(string)$userId);
            } elseif ($purpose === 'EMAIL_VERIFY') {
                $activate = $pdo->prepare(
                    "UPDATE usuarios AS u SET active = 1, last_login_at = NOW()
                     WHERE u.id = :id AND u.active = 0
                       AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                                   WHERE ur.user_id = u.id AND r.code = 'PATIENT')"
                );
                $activate->execute(['id' => $userId]);
                if ($activate->rowCount() !== 1) {
                    $pdo->commit();
                    return null;
                }
            } elseif ($purpose === 'PASSWORD_RESET') {
                self::rememberPreviousPassword($pdo, $userId, (string) $account['password_hash']);
                $reset = $pdo->prepare(
                    "UPDATE usuarios AS u SET password_hash = :password_hash,
                     password_changed_at = NOW(), must_change_password = 0,
                     failed_login_attempts = 0, locked_until = NULL, auth_version = auth_version + 1
                     WHERE u.id = :id AND u.active = 1
                       AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                                   WHERE ur.user_id = u.id AND r.code = 'PATIENT')"
                );
                $reset->execute(['password_hash' => Security::passwordHash($newPassword), 'id' => $userId]);
                if ($reset->rowCount() !== 1) {
                    $pdo->commit();
                    return null;
                }
            } else {
                $active = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id AND active = 1');
                $active->execute(['id' => $userId]);
                if (!$active->fetchColumn()) {
                    $pdo->commit();
                    return null;
                }
                $login = $pdo->prepare('UPDATE usuarios SET last_login_at = NOW(), failed_login_attempts=0, locked_until=NULL WHERE id = :id');
                $login->execute(['id' => $userId]);
            }

            $userStatement = $pdo->prepare(
                'SELECT id, display_name, must_change_password, auth_version FROM usuarios WHERE id = :id AND active = 1'
            );
            $userStatement->execute(['id' => $userId]);
            $user = $userStatement->fetch();
            if (!$user) {
                $pdo->commit();
                return null;
            }

            $roles = $pdo->prepare(
                'SELECT r.code FROM user_roles AS ur JOIN roles AS r ON r.id = ur.role_id
                 WHERE ur.user_id = :id ORDER BY r.code'
            );
            $roles->execute(['id' => $userId]);
            $user['roles'] = array_column($roles->fetchAll(), 'code');
            Audit::record($pdo,$userId,'PIN_VERIFY','usuarios',(string)$userId);
            $pdo->commit();
            return $user;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($error instanceof \PDOException && (int)($error->errorInfo[1]??0)===1644) return null;
            throw $error;
        }
    }

    private static function emailIsExclusive(PDO $pdo, int $userId): bool
    {
        // Mensaje amistoso; la protección definitiva y concurrente está en los triggers.
        $q=$pdo->prepare('SELECT COUNT(*) FROM usuarios other JOIN usuarios own ON own.id=? WHERE other.email=own.email AND other.id<>own.id');
        $q->execute([$userId]);
        return (int)$q->fetchColumn()===0;
    }

    // AUTH-03 · Revalidación de sesión
    // Consulta la cuenta asociada a la sesión. Una cuenta inactiva o con una versión de
    // autenticación distinta deja de ser válida para esa sesión.
    public static function currentUser(): ?array
    {
        if (!isset($_SESSION['auth']['user_id'], $_SESSION['auth']['started_at'], $_SESSION['auth']['last_seen'])) {
            return null;
        }
        if (time() - (int) $_SESSION['auth']['last_seen'] > SESSION_IDLE_SECONDS
            || time() - (int) $_SESSION['auth']['started_at'] > SESSION_MAX_SECONDS) {
            self::logout();
            return null;
        }

        $pdo = Database::connection();
        $statement = $pdo->prepare(
            'SELECT id, display_name, active, must_change_password, auth_version FROM usuarios WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $_SESSION['auth']['user_id']]);
        $user = $statement->fetch();
        if (!$user || (int) $user['active'] !== 1
            || (int) $user['auth_version'] !== (int) $_SESSION['auth']['auth_version']) {
            self::logout();
            return null;
        }

        $roles = $pdo->prepare(
            'SELECT r.code FROM user_roles AS ur JOIN roles AS r ON r.id = ur.role_id
             WHERE ur.user_id = :id ORDER BY r.code'
        );
        $roles->execute(['id' => $user['id']]);
        $user['roles'] = array_column($roles->fetchAll(), 'code');
        $_SESSION['auth']['last_seen'] = time();
        return $user;
    }

    public static function passwordMatchesHistory(PDO $pdo, int $userId, string $candidate, string $currentHash): bool
    {
        if (password_verify($candidate, $currentHash)) {
            return true;
        }
        $query = $pdo->prepare('SELECT password_hash FROM user_password_history WHERE user_id = ?');
        $query->execute([$userId]);
        $previousHash = $query->fetchColumn();
        return $previousHash !== false && password_verify($candidate, (string) $previousHash);
    }

    public static function rememberPreviousPassword(PDO $pdo, int $userId, string $passwordHash): void
    {
        $query = $pdo->prepare(
            'INSERT INTO user_password_history (user_id, password_hash) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), changed_at = CURRENT_TIMESTAMP'
        );
        $query->execute([$userId, $passwordHash]);
    }

    public static function login(array $user): void
    {
        // Seguridad: renovar el ID tras MFA evita fijación de sesión.
        session_regenerate_id(true);
        unset($_SESSION['pending_auth']);
        $_SESSION['auth'] = [
            'user_id' => (int) $user['id'],
            'roles' => $user['roles'],
            'auth_version' => (int) $user['auth_version'],
            'started_at' => time(),
            'last_seen' => time(),
        ];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }

    private static function createChallenge(PDO $pdo, int $userId, string $purpose): ?array
    {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();

        }
        try {
            $q = $pdo->prepare('SELECT auth_version FROM usuarios WHERE id=? FOR UPDATE');
            $q->execute([$userId]);
            $version = $q->fetchColumn();
            if ($version === false) throw new \RuntimeException('Account missing.');

            $recent = $pdo->prepare(
                'SELECT COUNT(*) FROM auth_email_codes
                 WHERE user_id = :user_id AND purpose = :purpose
                   AND created_at >= (NOW() - INTERVAL 15 MINUTE)'
            );
            $recent->execute(['user_id' => $userId, 'purpose' => $purpose]);
            if ((int) $recent->fetchColumn() >= 3) {
                if ($ownsTransaction) {
                    $pdo->commit();
                }
                return null;
            }

            $recentByIp = $pdo->prepare(
                'SELECT COUNT(*) FROM auth_email_codes
                 WHERE ip_hash = :ip_hash AND created_at >= (NOW() - INTERVAL 15 MINUTE)'
            );
            $recentByIp->execute(['ip_hash' => Security::ipDigest()]);
            if ((int) $recentByIp->fetchColumn() >= 30) {
                if ($ownsTransaction) {
                    $pdo->commit();
                }
                return null;
            }

            $invalidate = $pdo->prepare(
                'UPDATE auth_email_codes SET consumed_at = NOW()
                 WHERE user_id = :user_id AND purpose = :purpose AND consumed_at IS NULL'
            );
            $invalidate->execute(['user_id' => $userId, 'purpose' => $purpose]);

            $code = (string) random_int(100000, 999999);
            $digest = hash_hmac('sha256', $userId . ':' . $purpose . ':' . $code, \app_key());
            $insert = $pdo->prepare(
                'INSERT INTO auth_email_codes (user_id, purpose, token_hash, ip_hash, expires_at, issued_auth_version)
                 VALUES (:user_id, :purpose, :token_hash, :ip_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE), :issued_version)'
            );
            $insert->execute([
                'user_id' => $userId,
                'purpose' => $purpose,
                'token_hash' => $digest,
                'issued_version' => (int)$version,
                'ip_hash' => Security::ipDigest(),
            ]);
            $id = (int) $pdo->lastInsertId();
            if ($ownsTransaction) {
                $pdo->commit();
            }
            return ['challenge_id' => $id, 'code' => $code];
        } catch (Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}