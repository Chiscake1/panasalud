<?php
declare(strict_types=1);
namespace Panasalud;
use PDO;
final class AdminService {
    public static function authorized(array $user): bool {
        return self::centers($user) !== [];
    }

    public static function centers(array $user): array {
        if ((int)($_SESSION['auth']['user_id']??0)!==(int)$user['id']
            || APP_PORTAL !== 'staff'
            || ($_SESSION['auth']['portal']??'') !== 'staff'
            || (int)$user['must_change_password']!==0
            || !in_array('APP_ADMIN',$user['roles'],true)) return [];

        return (new AccessPolicy($user))->staffAdminCenters();
    }

    private static function targetPredicate(array $centers): string {
        $placeholders = implode(',', array_fill(0, count($centers), '?'));
        return "EXISTS (
            SELECT 1 FROM user_role_centers uc JOIN centers c ON c.id=uc.center_id AND c.active=1
            WHERE uc.user_id=u.id AND uc.center_id IN ($placeholders)
        )";
    }

    public static function listUsers(array $actor): array {
        $centers = self::centers($actor);
        if (!$centers) return [];

        $q = Database::connection()->prepare(
            "SELECT u.id,u.usuario,u.display_name,u.active,u.must_change_password,
                    u.failed_login_attempts,u.locked_until,(u.locked_until>NOW()) AS login_locked,
                    GROUP_CONCAT(DISTINCT r.code ORDER BY r.code SEPARATOR ', ') AS roles
             FROM usuarios u
             LEFT JOIN user_roles ur ON ur.user_id=u.id
             LEFT JOIN roles r ON r.id=ur.role_id
             WHERE " . self::targetPredicate($centers) . "
             GROUP BY u.id,u.usuario,u.display_name,u.active,u.must_change_password,
                      u.failed_login_attempts,u.locked_until
             ORDER BY u.id"
        );
        $q->execute($centers);
        return $q->fetchAll();
    }

    public static function listCenters(array $actor): array {
        $centers = self::centers($actor);
        if (!$centers) return [];
        $placeholders = implode(',', array_fill(0, count($centers), '?'));
        $q = Database::connection()->prepare(
            "SELECT id, name FROM centers WHERE active=1 AND id IN ($placeholders) ORDER BY name"
        );
        $q->execute($centers);
        return $q->fetchAll();
    }
    public static function unlock(array $actor, int $targetId, string $reason, bool $confirmed): array {
        if (!self::authorized($actor)) throw new \RuntimeException('Not authorized.');
        $reason=trim($reason);
        $length=preg_match_all('/./us',$reason);
        if (!$confirmed || $targetId<1 || $targetId===(int)$actor['id']
            || $length===false || $length<10 || $length>160 || strlen($reason)>240
            || preg_match('/[\x00-\x1f\x7f]/',$reason)) {
            return ['errors'=>['Confirma el desbloqueo de otra cuenta e indica un motivo de 10 a 160 caracteres (máximo 240 bytes).']];
        }
        $pdo=Database::connection();
        try {
            $pdo->beginTransaction();
            // Orden estable para reducir interbloqueos entre administradores.
            $ids=[(int)$actor['id'],$targetId];sort($ids);
            $rows=[];
            foreach ($ids as $id) {
                $q=$pdo->prepare('SELECT id,active,must_change_password,auth_version,failed_login_attempts,locked_until FROM usuarios WHERE id=? FOR UPDATE');
                $q->execute([$id]);$row=$q->fetch();if ($row) $rows[$id]=$row;
            }
            $admin=$rows[(int)$actor['id']]??null;$target=$rows[$targetId]??null;
            if (!$admin || (int)$admin['active']!==1 || (int)$admin['must_change_password']!==0
                || (int)$admin['auth_version']!==(int)($_SESSION['auth']['auth_version']??-1)
                || !self::authorized($actor)) throw new \RuntimeException('Authorization changed.');
            $centers = self::centers($actor);
            if (!$centers) throw new \RuntimeException('Authorization changed.');
            $q = $pdo->prepare(
                'SELECT center_id FROM user_role_centers WHERE user_id=? LOCK IN SHARE MODE'
            );
            $q->execute([$targetId]);
            $targetCenters = array_unique(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)));
            if (!$target || (int)$target['active']!==1 || !$targetCenters
                || array_diff($targetCenters, $centers)) {
                $pdo->rollBack();
                return ['errors'=>['La cuenta no está disponible para desbloqueo en tu ámbito.']];
            }
            if ((int)$target['failed_login_attempts']===0 && $target['locked_until']===null) {
                $pdo->rollBack();return ['errors'=>['La cuenta no tiene fallos ni bloqueo temporal que retirar.']];
            }
            $cutoff=(string)$pdo->query('SELECT COALESCE(MAX(id),0) FROM login_attempts')->fetchColumn();
            $detail=json_encode(['reason'=>$reason,'previous_failures'=>(int)$target['failed_login_attempts'],
                'previous_locked_until'=>$target['locked_until'],'attempt_cutoff'=>$cutoff],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            if (strlen($detail)>500) throw new \RuntimeException('Audit detail too long.');
            $pdo->prepare('UPDATE usuarios SET failed_login_attempts=0,locked_until=NULL,auth_version=auth_version+1 WHERE id=?')->execute([$targetId]);
            $pdo->prepare('UPDATE auth_email_codes SET consumed_at=NOW() WHERE user_id=? AND consumed_at IS NULL')->execute([$targetId]);
            $pdo->prepare("INSERT INTO audit_events(actor_user_id,action,object_type,object_id,result,detail)
                VALUES(?,'ACCOUNT_UNLOCK','usuarios',?,'SUCCESS',?)")->execute([$actor['id'],(string)$targetId,$detail]);
            $pdo->commit();return ['unlocked_id'=>$targetId];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }
    // PERSONAL-01 · Preparación del alta
    // Asocia el alta a una ficha libre del padrón y valida los roles, el centro y el motivo.
    // Guarda la solicitud con un hash de la contraseña inicial. La cuenta se crea al aplicar la
    // aprobación.
    public static function create(array $actor, array $in): array {
        if (!in_array($in['link_existing'] ?? '', ['', '0'], true)) {
            return ['errors'=>['El alta de personal requiere una ficha sin cuenta previa.']];
        }
        $identity = RegistryService::validateIdentity($in);
        if (isset($identity['errors'])) return $identity;
        $username = trim((string)($in['username'] ?? ''));
        $email = Security::normalizedIdentifier((string)($in['email'] ?? ''));
        $password = (string)($in['password'] ?? '');
        $confirmation = (string)($in['password_confirm'] ?? '');
        $center = (int)filter_var($in['center_id'] ?? '', FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
        $rawRoles = $in['roles'] ?? [];
        $reason = self::requestReason((string)($in['reason'] ?? ''));
        if (!$center || !$reason || !is_array($rawRoles) || !$rawRoles
            || array_filter($rawRoles, static fn($role) => !in_array($role, ['DOCTOR','SECRETARY'], true))
            || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{2,49}$/D', $username)
            || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['errors'=>['Revisa el usuario, correo, centro, roles ordinarios y motivo de la solicitud.']];
        }
        $errors = Security::passwordErrors($password);
        if ($password !== $confirmation) $errors[] = 'Las contraseñas no coinciden.';
        if ($errors) return ['errors'=>$errors];
        $doctor = in_array('DOCTOR', $rawRoles, true);
        $secretary = in_array('SECRETARY', $rawRoles, true);
        $specialty = null;
        $license = null;
        if ($doctor) {
            $specialty = filter_var($in['specialty_id'] ?? '', FILTER_VALIDATE_INT,
                ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
            $license = trim((string)($in['license_code'] ?? ''));
            if (!$specialty || $license === '' || strlen($license)>40) {
                return ['errors'=>['Indica la licencia y especialidad del médico.']];
            }
        }
        $hash = Security::passwordHash($password);

        return self::saveRequest($actor, $center, static function (PDO $pdo) use (
            $identity, $username, $email, $doctor, $secretary,
            $specialty, $license, $hash
        ): array {
            $person = RegistryService::findForStaff($pdo, $identity);
            if (!$person) return ['errors'=>['La identidad no coincide con el padrón.']];
            $q = $pdo->prepare('SELECT id FROM usuarios WHERE usuario=? LIMIT 1');
            $q->execute([$username]);
            if ($person['claimed_user_id'] !== null || $q->fetchColumn()) {
                return ['errors'=>['La identidad o el nombre de usuario ya tienen una cuenta.']];
            }
            if ($doctor) {
                $q = $pdo->prepare('SELECT id FROM specialties WHERE id=? AND active=1 LOCK IN SHARE MODE');
                $q->execute([$specialty]);
                if (!$q->fetchColumn()) return ['errors'=>['Especialidad no disponible.']];
            }
            return ['values'=>['CREATE', $person['id'], null, $username, $email,
                $identity['display_name'], null, $hash,
                (int)$doctor, (int)$secretary, $specialty, $license]];
        }, $reason);
    }

    public static function requestDisplayName(array $actor, int $center, int $target, string $name, string $why): array {
        $name = preg_replace('/\s+/u', ' ', trim($name)) ?? '';
        $reason = self::requestReason($why);
        if (!$reason || $center < 1 || $target < 1 || $target === (int)$actor['id']
            || strlen($name) > 120 || !preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .’'\\-]*$/uD", $name)) {
            return ['errors'=>['Indica un nombre visible válido y el motivo de la edición.']];
        }
        return self::saveRequest($actor, $center, static function (PDO $pdo) use ($center, $target, $name): array {
            $q = $pdo->prepare(
                "SELECT u.person_id,u.display_name FROM usuarios u
                 WHERE u.id=? AND u.active=1
                 AND EXISTS (
                    SELECT 1 FROM user_role_centers uc JOIN roles r ON r.id=uc.role_id
                    WHERE uc.user_id=u.id AND uc.center_id=? AND r.code IN ('DOCTOR','SECRETARY')
                 )
                 AND NOT EXISTS (SELECT 1 FROM user_role_centers uc WHERE uc.user_id=u.id AND uc.center_id<>?)
                 AND NOT EXISTS (
                    SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id
                    WHERE ur.user_id=u.id AND r.code IN ('APP_ADMIN','DIRECTOR','CENTER_ADMIN')
                 ) FOR UPDATE"
            );
            $q->execute([$target, $center, $center]);
            $row = $q->fetch();
            if (!$row) return ['errors'=>['La cuenta no es elegible para edición en este centro.']];
            if ($name === $row['display_name']) return ['errors'=>['El nombre visible debe cambiar.']];
            return ['values'=>['EDIT', $row['person_id'], $target, null, null, $name,
                $row['display_name'], null, 0, 0, null, null]];
        }, $reason);
    }

    public static function assignmentSources(array $actor): array {
        $centers = self::centers($actor);
        if (!$centers) return [];
        $args = implode(',', array_fill(0,count($centers),'?'));
        $q = Database::connection()->prepare(
            "SELECT u.id,u.usuario,u.display_name,c.id AS center_id,c.name AS center_name,r.code AS role
             FROM usuarios u
             JOIN user_roles ur ON ur.user_id=u.id
             JOIN roles r ON r.id=ur.role_id AND r.code IN ('DOCTOR','SECRETARY')
             JOIN user_role_centers uc ON uc.user_id=u.id AND uc.role_id=r.id
             JOIN centers c ON c.id=uc.center_id AND c.active=1
             WHERE u.active=1 AND u.id<>? AND c.id IN ($args)
               AND NOT EXISTS (
                   SELECT 1 FROM user_roles ur2 JOIN roles r2 ON r2.id=ur2.role_id
                   WHERE ur2.user_id=u.id AND r2.code NOT IN ('PATIENT','DOCTOR','SECRETARY')
               )
             ORDER BY c.name,u.display_name,u.id,r.code"
        );
        $q->execute([(int)$actor['id'],...$centers]);
        return $q->fetchAll();
    }

    public static function requestAssignment(array $actor, array $in): array {
        $reason = self::requestReason($in['reason']);
        $action = $in['assignment_action'];
        $role = $in['destination_role'];
        if (!$reason || !in_array($action,['ADD','REPLACE'],true)
            || !in_array($role,['DOCTOR','SECRETARY'],true)
            || !preg_match('/^([1-9][0-9]{0,9}):([1-9][0-9]{0,9}):(DOCTOR|SECRETARY)$/D',$in['origin'],$match)) {
            return ['errors'=>['Selecciona la asignación de origen, la operación, el rol de destino y un motivo válido.']];
        }
        $target = (int)$match[1];
        $origin = (int)$match[2];
        $originRole = $match[3];
        $options = ['options'=>['min_range'=>1,'max_range'=>2147483647]];
        $destination = (int)filter_var($in['destination_center'],FILTER_VALIDATE_INT,$options);
        if ($target>2147483647 || $origin>2147483647 || $target===(int)$actor['id']
            || !$destination || ($origin===$destination && $originRole===$role)) {
            return ['errors'=>['Selecciona un destino o un rol distinto de la asignación de origen.']];
        }

        $license = trim($in['assignment_license']);
        $specialty = $in['assignment_specialty'];
        if ($license !== '' || $specialty !== '') {
            $specialty = filter_var($specialty,FILTER_VALIDATE_INT,$options);
            if ($role !== 'DOCTOR' || $license === '' || strlen($license)>40 || !$specialty) {
                return ['errors'=>['Completa licencia y especialidad juntas cuando el rol solicitado sea Médico.']];
            }
        } else {
            $license = null;
            $specialty = null;
        }

        return self::saveRequest($actor,$origin,static function (PDO $pdo) use (
            $target,$origin,$originRole,$destination,$role,$action,$specialty,$license
        ): array {
            $q = $pdo->prepare(
                "SELECT u.person_id FROM usuarios u
                 JOIN patient_registry pr ON pr.id=u.person_id AND pr.claimed_user_id=u.id AND pr.active=1
                 JOIN user_roles ur ON ur.user_id=u.id
                 JOIN roles r ON r.id=ur.role_id AND r.code=?
                 JOIN user_role_centers uc ON uc.user_id=u.id AND uc.role_id=r.id AND uc.center_id=?
                 WHERE u.id=? AND u.active=1
                   AND NOT EXISTS (
                       SELECT 1 FROM user_roles ur2 JOIN roles r2 ON r2.id=ur2.role_id
                       WHERE ur2.user_id=u.id AND r2.code NOT IN ('PATIENT','DOCTOR','SECRETARY')
                   ) FOR UPDATE"
            );
            $q->execute([$originRole,$origin,$target]);
            $person = $q->fetchColumn();
            if ($person === false) return ['errors'=>['La asignación de origen ya no está disponible.']];

            $q = $pdo->prepare('SELECT id FROM centers WHERE id=? AND active=1 LOCK IN SHARE MODE');
            $q->execute([$destination]);
            if (!$q->fetchColumn()) return ['errors'=>['El centro de destino no está activo.']];
            $q = $pdo->prepare(
                'SELECT 1 FROM user_role_centers uc JOIN roles r ON r.id=uc.role_id
                 WHERE uc.user_id=? AND uc.center_id=? AND r.code=? LOCK IN SHARE MODE'
            );
            $q->execute([$target,$destination,$role]);
            if ($q->fetchColumn()) return ['errors'=>['La cuenta ya tiene la asignación de destino.']];

            if ($specialty !== null) {
                $q = $pdo->prepare('SELECT id FROM specialties WHERE id=? AND active=1 LOCK IN SHARE MODE');
                $q->execute([$specialty]);
                if (!$q->fetchColumn()) return ['errors'=>['La especialidad seleccionada no está activa.']];
            } elseif ($role === 'DOCTOR') {
                $q = $pdo->prepare(
                    'SELECT 1 FROM doctors d JOIN doctor_specialties ds ON ds.doctor_user_id=d.user_id
                     JOIN specialties s ON s.id=ds.specialty_id AND s.active=1
                     WHERE d.user_id=? LIMIT 1 LOCK IN SHARE MODE'
                );
                $q->execute([$target]);
                if (!$q->fetchColumn()) return ['errors'=>['El rol Médico requiere licencia y especialidad.']];
            }
            return ['values'=>['ASSIGNMENT',$person,$target,null,null,null,null,null,0,0,$specialty,$license],
                'assignment'=>[$destination,$origin,$originRole,$role,$action]];
        },$reason);
    }

    private static function decideAssignment(PDO $pdo,int $actor,int $id,string $decision,string $reason): array {
        if ($pdo->inTransaction()) throw new \LogicException('Decisión de asignación requiere transacción propia.');
        try {
            $q = $pdo->prepare('CALL ps_decide_staff_assignment(?,?,?,?,?)');
            $q->execute([$actor,(int)($_SESSION['auth']['auth_version'] ?? -1),$id,$decision,$reason]);
            $q->closeCursor();
            return ['decided_id'=>$id];
        } catch (\PDOException $error) {
            $details = (string)($error->errorInfo[2] ?? '');
            $message = match ($details) {
                'B3_NOT_AVAILABLE' => 'La solicitud ya no está disponible para tu cuenta.',
                'B3_REQUESTER_SCOPE' => 'El solicitante ya no administra el centro de origen. Puedes rechazar la solicitud.',
                'B3_ACTIVE_AGENDA' => 'La asignación médica de origen aún tiene una agenda activa o citas futuras.',
                'B3_MEDICAL_PROFILE' => 'Revisa la licencia o especialidad de la cuenta.',
                'B3_TARGET_CHANGED','B3_ORIGIN_CHANGED','B3_DESTINATION_EXISTS' =>
                    'La cuenta o sus asignaciones cambiaron desde el envío.',
                'B3_INVALID' => 'Revisa los datos de la solicitud y la decisión.',
                default => null,
            };
            if ($message !== null) return ['errors'=>[$message]];
            if (in_array((int)($error->errorInfo[1] ?? 0),[1062,1644,1205,1213,4025],true)) {
                return ['errors'=>['Los datos cambiaron o entraron en conflicto. Revisa la solicitud antes de decidir otra vez.']];
            }
            throw $error;
        }
    }

    private static function requestReason(string $reason): ?string {
        $reason = trim($reason);
        $length = preg_match_all('/./us', $reason);
        if ($length === false || $length < 10 || $length > 240 || preg_match('/[[:cntrl:]]/u', $reason)) {
            return null;
        }
        return $reason;
    }

    private static function saveRequest(array $actor, int $center, callable $validate, string $reason): array {
        if (!in_array($center, self::centers($actor), true)) {
            return ['errors'=>['El centro de la solicitud no está disponible.']];
        }
        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            $q = $pdo->prepare(
                'SELECT auth_version FROM usuarios WHERE id=? AND active=1 AND must_change_password=0 FOR UPDATE'
            );
            $q->execute([$actor['id']]);
            $version = $q->fetchColumn();
            if ($version === false || (int)$version !== (int)($_SESSION['auth']['auth_version'] ?? -1)) {
                $pdo->rollBack();
                return ['errors'=>['Vuelve a iniciar sesión para presentar una solicitud.']];
            }
            $q = $pdo->prepare(
                "SELECT p.code FROM user_role_centers uc
                 JOIN user_roles ur ON ur.user_id=uc.user_id AND ur.role_id=uc.role_id
                 JOIN roles r ON r.id=uc.role_id AND r.code='APP_ADMIN'
                 JOIN centers c ON c.id=uc.center_id AND c.active=1
                 JOIN role_permissions rp ON rp.role_id=r.id AND rp.scope='CENTER'
                 JOIN permissions p ON p.id=rp.permission_id AND p.code IN ('user.manage','role.manage')
                 WHERE uc.user_id=? AND uc.center_id=? LOCK IN SHARE MODE"
            );
            $q->execute([$actor['id'], $center]);
            if (count(array_unique($q->fetchAll(PDO::FETCH_COLUMN))) !== 2) {
                $pdo->rollBack();
                return ['errors'=>['El centro de la solicitud no está disponible.']];
            }
            $result = $validate($pdo);
            if (isset($result['errors'])) {
                $pdo->rollBack();
                return $result;
            }
            $q = $pdo->prepare(
                'INSERT INTO staff_account_requests
                    (center_id,requested_by,request_reason,request_type,person_id,target_user_id,
                     proposed_username,proposed_email,proposed_display_name,previous_display_name,
                     initial_password_hash,doctor_requested,secretary_requested,specialty_id,license_code,
                     origin_center_id,origin_role,destination_role,assignment_action)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            [$destination,$origin,$originRole,$role,$action] =
                $result['assignment'] ?? [$center,null,null,null,null];
            $q->execute([$destination,$actor['id'],$reason,...$result['values'],
                $origin,$originRole,$role,$action]);
            $id = (int)$pdo->lastInsertId();
            Audit::record($pdo, (int)$actor['id'], 'STAFF_REQUEST_CREATE', 'staff_account_requests', (string)$id);
            $pdo->commit();
            return ['request_id'=>$id];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof \PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['errors'=>['Ya existe una solicitud pendiente para esta persona.']];
            }
            throw $e;
        }
    }

    public static function reviewQueue(AccessPolicy $policy): array {
        $centers = $policy->centers(['staff.request.review']);
        if (!$centers) return [];

        $args = implode(',', array_fill(0, count($centers), '?'));
        $q = Database::connection()->prepare(
            "SELECT sr.id,sr.request_type,sr.status,sr.requested_by,sr.requested_at,
                    sr.request_reason,sr.previous_display_name,sr.proposed_display_name,
                    sr.proposed_username,sr.doctor_requested,sr.secretary_requested,
                    sr.origin_role,sr.destination_role,sr.assignment_action,oc.name AS origin_center,
                    sr.decision_reason,sr.decided_at,
                    requestor.display_name AS requester, target.display_name AS target_name,
                    decider.display_name AS reviewer, c.name AS center_name,
                    sp.name AS specialty_name
             FROM staff_account_requests sr
             JOIN centers c ON c.id=sr.center_id AND c.active=1
             JOIN usuarios requestor ON requestor.id=sr.requested_by
             LEFT JOIN usuarios target ON target.id=sr.target_user_id
             LEFT JOIN usuarios decider ON decider.id=sr.decided_by
             LEFT JOIN centers oc ON oc.id=sr.origin_center_id
             LEFT JOIN specialties sp ON sp.id=sr.specialty_id
             WHERE sr.center_id IN ($args)
             ORDER BY (sr.status='PENDING') DESC, sr.id DESC LIMIT 100"
        );
        $q->execute($centers);
        return $q->fetchAll();
    }

    // PERSONAL-02 · Decisión de alta o edición
    // Comprueba que Dirección pueda revisar el centro. Para altas y ediciones, bloquea la
    // solicitud, valida que esté pendiente y separa al solicitante del revisor. La aprobación
    // aplica el cambio.
    public static function decide(array $actor, AccessPolicy $policy, int $id, string $decision, string $why): array {
        $reason = self::requestReason($why);
        if ($id < 1 || !$reason || !in_array($decision, ['APPROVED','REJECTED'], true)) {
            return ['errors'=>['Selecciona una decisión e indica un motivo de 10 a 240 caracteres.']];
        }
        $actorId = (int)$actor['id'];
        $centers = $policy->centers(['staff.request.review']);
        if ($policy->userId() !== $actorId || !$centers) {
            return ['errors'=>['Solicitud no disponible para esta cuenta.']];
        }

        $args = implode(',', array_fill(0, count($centers), '?'));
        $pdo = Database::connection();
        $q = $pdo->prepare("SELECT request_type FROM staff_account_requests WHERE id=? AND center_id IN ($args)");
        $q->execute([$id,...$centers]);
        if ($q->fetchColumn() === 'ASSIGNMENT') {
            $q->closeCursor();
            return self::decideAssignment($pdo,$actorId,$id,$decision,$reason);
        }
        $q->closeCursor();
        try {
            $pdo->beginTransaction();
            $q = $pdo->prepare(
                "SELECT id,request_type,status,center_id,person_id,target_user_id,requested_by,
                        proposed_username,proposed_email,proposed_display_name,previous_display_name,
                        initial_password_hash,doctor_requested,secretary_requested,specialty_id,license_code
                 FROM staff_account_requests WHERE id=? AND center_id IN ($args) FOR UPDATE"
            );
            $q->execute([$id, ...$centers]);
            $request = $q->fetch();
            if (!$request) throw new \DomainException('Solicitud no disponible para esta cuenta.');
            if ((int)$request['requested_by'] === $actorId) {
                throw new \DomainException('Otra persona de Dirección debe resolver esta solicitud.');
            }
            if ($request['status'] !== 'PENDING') {
                throw new \DomainException('La solicitud ya fue resuelta.');
            }

            $center = (int)$request['center_id'];
            $q = $pdo->prepare(
                "SELECT auth_version FROM usuarios
                 WHERE id=? AND active=1 AND must_change_password=0 LOCK IN SHARE MODE"
            );
            $q->execute([$actorId]);
            $version = $q->fetchColumn();
            if ($version === false || (int)$version !== (int)($_SESSION['auth']['auth_version'] ?? -1)
                || !self::hasRequestScope($pdo,$actorId,$center,'DIRECTOR',['staff.request.review'])) {
                throw new \DomainException('Tu autorización cambió. Vuelve a iniciar sesión.');
            }

            $result = null;
            if ($decision === 'APPROVED') {
                if (!self::hasRequestScope($pdo,(int)$request['requested_by'],$center,
                    'APP_ADMIN',['user.manage','role.manage'])) {
                    throw new \DomainException('El solicitante ya no administra este centro. Puedes rechazar la solicitud.');
                }
                $result = self::applyStaffRequest($pdo,$request);
            }

            $q = $pdo->prepare(
                "UPDATE staff_account_requests
                 SET status=?,decided_by=?,decided_at=UTC_TIMESTAMP(6),decision_reason=?,
                     result_user_id=?,initial_password_hash=NULL
                 WHERE id=? AND status='PENDING'"
            );
            $q->execute([$decision,$actorId,$reason,$result,$id]);
            if ($q->rowCount() !== 1) throw new \DomainException('La solicitud ya fue resuelta.');

            $metadata = json_encode(
                ['center_id'=>$center,'request_type'=>$request['request_type'],
                 'requested_by'=>(int)$request['requested_by'],
                 'fields'=>$decision !== 'APPROVED' ? [] : match ($request['request_type']) {
                     'EDIT' => ['display_name'],
                     default => ['account','roles'],
                 }],
                JSON_THROW_ON_ERROR
            );
            $q = $pdo->prepare(
                "INSERT INTO audit_events(actor_user_id,action,object_type,object_id,result,detail)
                 VALUES(?,?,'staff_account_requests',?,'SUCCESS',?)"
            );
            $q->execute([$actorId,'STAFF_REQUEST_'.$decision,(string)$id,$metadata]);
            $pdo->commit();
            return ['decided_id'=>$id];
        } catch (\DomainException $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return ['errors'=>[$error->getMessage()]];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($error instanceof \PDOException) {
                $code = (int)($error->errorInfo[1] ?? 0);
                if (in_array($code,[1062,1644,1205,1213,4025],true)) {
                    return ['errors'=>['Los datos cambiaron o entraron en conflicto. Revisa la solicitud antes de decidir otra vez.']];
                }
            }
            throw $error;
        }
    }

    private static function hasRequestScope(PDO $pdo,int $user,int $center,string $role,array $permissions): bool {
        $args = implode(',', array_fill(0, count($permissions), '?'));
        $q = $pdo->prepare(
            "SELECT p.code FROM user_role_centers uc
             JOIN usuarios u ON u.id=uc.user_id AND u.active=1 AND u.must_change_password=0
             JOIN user_roles ur ON ur.user_id=uc.user_id AND ur.role_id=uc.role_id
             JOIN roles r ON r.id=ur.role_id AND r.code=?
             JOIN centers c ON c.id=uc.center_id AND c.active=1
             JOIN role_permissions rp ON rp.role_id=r.id AND rp.scope='CENTER'
             JOIN permissions p ON p.id=rp.permission_id AND p.code IN ($args)
             WHERE uc.user_id=? AND uc.center_id=? LOCK IN SHARE MODE"
        );
        $q->execute([$role,...$permissions,$user,$center]);
        return count(array_unique($q->fetchAll(PDO::FETCH_COLUMN))) === count($permissions);
    }

    private static function applyStaffRequest(PDO $pdo,array $request): int {
        $person = (int)$request['person_id'];
        $center = (int)$request['center_id'];
        $kind = $request['request_type'];
        if (!in_array($kind, ['CREATE','EDIT'], true)) {
            throw new \DomainException('Este tipo de solicitud ya no está disponible.');
        }
        $q = $pdo->prepare('SELECT id,claimed_user_id FROM patient_registry WHERE id=? AND active=1 FOR UPDATE');
        $q->execute([$person]);
        $record = $q->fetch();
        if (!$record) throw new \DomainException('La ficha ya no está disponible.');

        if ($kind === 'CREATE') {
            if ($record['claimed_user_id'] !== null || empty($request['initial_password_hash'])) {
                throw new \DomainException('La ficha ya está vinculada o el alta perdió sus datos de acceso.');
            }
            $q = $pdo->prepare(
                'INSERT INTO usuarios(usuario,password_hash,display_name,email,person_id,active,must_change_password)
                 VALUES(?,?,?,?,?,1,1)'
            );
            $q->execute([$request['proposed_username'],$request['initial_password_hash'],
                $request['proposed_display_name'],$request['proposed_email'],$person]);
            $id = (int)$pdo->lastInsertId();
            $q = $pdo->prepare('UPDATE patient_registry SET claimed_user_id=? WHERE id=? AND claimed_user_id IS NULL');
            $q->execute([$id,$person]);
            if ($q->rowCount() !== 1) throw new \DomainException('La ficha ya está vinculada.');
        } else {
            $id = (int)$request['target_user_id'];
            if ($id < 1 || (int)$record['claimed_user_id'] !== $id) {
                throw new \DomainException('La cuenta vinculada cambió desde el envío.');
            }
            $q = $pdo->prepare('SELECT display_name FROM usuarios WHERE id=? AND person_id=? AND active=1 FOR UPDATE');
            $q->execute([$id,$person]);
            $target = $q->fetch();
            if (!$target) throw new \DomainException('La cuenta ya no está disponible.');

            $q = $pdo->prepare(
                'SELECT r.code FROM user_roles ur JOIN roles r ON r.id=ur.role_id
                 WHERE ur.user_id=? LOCK IN SHARE MODE'
            );
            $q->execute([$id]);
            $roles = $q->fetchAll(PDO::FETCH_COLUMN);
            $q = $pdo->prepare(
                'SELECT uc.center_id,r.code FROM user_role_centers uc JOIN roles r ON r.id=uc.role_id
                 WHERE uc.user_id=? LOCK IN SHARE MODE'
            );
            $q->execute([$id]);
            $assignments = $q->fetchAll();
            $assignedCenters = array_map('intval',array_column($assignments,'center_id'));
            if (array_diff($roles,['PATIENT','DOCTOR','SECRETARY']) || array_diff($assignedCenters,[$center])) {
                throw new \DomainException('La cuenta requiere revisión por uno de sus roles o centros.');
            }

            if ($kind === 'EDIT') {
                $ordinary = array_intersect(array_column($assignments,'code'),['DOCTOR','SECRETARY']);
                if (!$ordinary || $target['display_name'] !== $request['previous_display_name']) {
                    throw new \DomainException('La cuenta o su nombre visible cambió desde el envío.');
                }
                $name = $request['proposed_display_name'];
                if (!is_string($name) || $name === $target['display_name'] || strlen($name)>120
                    || !preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .’'\\-]*$/uD",$name)) {
                    throw new \DomainException('El nombre propuesto no es válido.');
                }
                $q = $pdo->prepare('UPDATE usuarios SET display_name=? WHERE id=?');
                $q->execute([$name,$id]);
                return $id;
            }

        }

        $roles = [];
        if ((int)$request['doctor_requested'] === 1) $roles[] = 'DOCTOR';
        if ((int)$request['secretary_requested'] === 1) $roles[] = 'SECRETARY';
        if (!$roles) throw new \DomainException('La solicitud no contiene roles ordinarios.');

        foreach ($roles as $code) {
            $q = $pdo->prepare('SELECT id FROM roles WHERE code=? LOCK IN SHARE MODE');
            $q->execute([$code]);
            $role = $q->fetchColumn();
            if ($role === false) throw new \DomainException('El rol solicitado ya no está disponible.');
            $q = $pdo->prepare('SELECT 1 FROM user_roles WHERE user_id=? AND role_id=? FOR UPDATE');
            $q->execute([$id,$role]);
            if (!$q->fetchColumn()) {
                $q = $pdo->prepare('INSERT INTO user_roles(user_id,role_id) VALUES(?,?)');
                $q->execute([$id,$role]);
            }
            $q = $pdo->prepare('SELECT 1 FROM user_role_centers WHERE user_id=? AND role_id=? AND center_id=? FOR UPDATE');
            $q->execute([$id,$role,$center]);
            if (!$q->fetchColumn()) {
                $q = $pdo->prepare('INSERT INTO user_role_centers(user_id,role_id,center_id) VALUES(?,?,?)');
                $q->execute([$id,$role,$center]);
            }
        }

        if (in_array('DOCTOR',$roles,true)) {
            $q = $pdo->prepare('SELECT id FROM specialties WHERE id=? AND active=1 LOCK IN SHARE MODE');
            $q->execute([$request['specialty_id']]);
            if (!$q->fetchColumn()) throw new \DomainException('La especialidad ya no está disponible.');
            $q = $pdo->prepare('SELECT license_code FROM doctors WHERE user_id=? FOR UPDATE');
            $q->execute([$id]);
            $license = $q->fetchColumn();
            if ($license !== false && $license !== $request['license_code']) {
                throw new \DomainException('La licencia no coincide con la registrada.');
            }
            if ($license === false) {
                $q = $pdo->prepare('INSERT INTO doctors(user_id,license_code) VALUES(?,?)');
                $q->execute([$id,$request['license_code']]);
            }
            $q = $pdo->prepare('SELECT 1 FROM doctor_specialties WHERE doctor_user_id=? AND specialty_id=? FOR UPDATE');
            $q->execute([$id,$request['specialty_id']]);
            if (!$q->fetchColumn()) {
                $q = $pdo->prepare('INSERT INTO doctor_specialties(doctor_user_id,specialty_id) VALUES(?,?)');
                $q->execute([$id,$request['specialty_id']]);
            }
        }
        return $id;
    }
}
