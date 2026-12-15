<?php
declare(strict_types=1);
namespace Panasalud;

use PDO;

final class AppointmentService
{
    private const JOINS = " FROM slots sl
        JOIN agenda_sessions ses ON ses.id=sl.session_id
        JOIN medical_agendas a ON a.id=ses.agenda_id
        JOIN doctors d ON d.user_id=a.doctor_user_id
        JOIN usuarios du ON du.id=d.user_id
        JOIN doctor_specialties ds ON ds.doctor_user_id=d.user_id AND ds.specialty_id=a.specialty_id
        JOIN specialties sp ON sp.id=ds.specialty_id
        JOIN centers c ON c.id=a.center_id
        JOIN user_roles dur ON dur.user_id=d.user_id
        JOIN roles dr ON dr.id=dur.role_id AND dr.code='DOCTOR'
        JOIN user_role_centers dc ON dc.user_id=dur.user_id AND dc.role_id=dur.role_id AND dc.center_id=c.id ";
    private const ELIGIBLE = " sl.state='ENABLED' AND sl.starts_at>UTC_TIMESTAMP()
        AND ses.active=1 AND a.active=1 AND du.active=1 AND sp.active=1 AND c.active=1
        AND NOT EXISTS (SELECT 1 FROM appointments occupied WHERE occupied.active_slot_id=sl.id)
        AND NOT EXISTS (SELECT 1 FROM appointments own JOIN slots old_slot ON old_slot.id=own.slot_id
            WHERE own.patient_id=? AND own.status='CONFIRMADA'
            AND old_slot.starts_at<sl.ends_at AND sl.starts_at<old_slot.ends_at) ";
    private const FIELDS = 'sl.id, sl.starts_at, sl.ends_at, a.doctor_user_id, a.specialty_id, a.center_id,
        du.display_name AS doctor_name, sp.name AS specialty_name, c.name AS center_name';

    public static function filters(array $input): array
    {
        if (array_diff(array_keys($input),['center_id','specialty_id','doctor_id','date'])) {
            throw new BookingFailure('La consulta contiene parámetros no admitidos.',400);
        }
        $filters=['center_id'=>null,'specialty_id'=>null,'doctor_id'=>null,'date'=>''];
        foreach (['center_id','specialty_id','doctor_id'] as $key) {
            if (!isset($input[$key]) || $input[$key]==='') continue;
            $filters[$key]=self::positiveId($input[$key]);
        }
        $today=new \DateTimeImmutable('today',new \DateTimeZone('America/Panama'));
        if (isset($input['date']) && $input['date']!=='') {
            if (!is_string($input['date'])) throw new BookingFailure('Fecha no válida.',400);
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$input['date'],new \DateTimeZone('America/Panama'));
            if (!$date || $date->format('Y-m-d')!==$input['date'] || $date<$today || $date>$today->modify('+90 days')) {
                throw new BookingFailure('Selecciona una fecha entre hoy y los próximos 90 días.',400);
            }
            $filters['date']=$date->format('Y-m-d');
        }
        return $filters;
    }

    public static function positiveId(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,9}$/D',$value) || (int)$value>2147483647) {
            throw new BookingFailure('Identificador no válido.',400);
        }
        return (int)$value;
    }

    public static function availability(AccessPolicy $policy,array $filters): array
    {
        if (!$policy->allows('appointment.book')) throw new BookingFailure('No tienes permiso para reservar.',403);
        $where=self::ELIGIBLE;$values=[$policy->userId()];
        foreach (['center_id'=>'a.center_id','specialty_id'=>'a.specialty_id','doctor_id'=>'a.doctor_user_id'] as $key=>$column) {
            if ($filters[$key]!==null) { $where.=' AND '.$column.'=?';$values[]=$filters[$key]; }
        }
        $day=new \DateTimeImmutable($filters['date'] ?: 'today',new \DateTimeZone('America/Panama'));
        $end=$day->modify($filters['date']!==''?'+1 day':'+30 days');
        $where.=' AND sl.starts_at>=? AND sl.starts_at<?';
        $values[]=$day->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $values[]=$end->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $q=Database::connection()->prepare('SELECT '.self::FIELDS.self::JOINS.' WHERE '.$where.' ORDER BY sl.starts_at,c.name,du.display_name,sl.id LIMIT 201');
        $q->execute($values);$rows=$q->fetchAll();$more=count($rows)>200;
        return ['rows'=>self::localRows(array_slice($rows,0,200)),'more'=>$more];
    }

    public static function catalogs(): array
    {
        $q=Database::connection()->query("SELECT DISTINCT c.id AS center_id,c.name AS center_name,
            sp.id AS specialty_id,sp.name AS specialty_name,d.user_id AS doctor_id,du.display_name AS doctor_name"
            .self::JOINS." WHERE a.active=1 AND ses.active=1 AND sl.state='ENABLED'
            AND sl.starts_at>UTC_TIMESTAMP() AND c.active=1 AND sp.active=1 AND du.active=1
            ORDER BY c.name,sp.name,du.display_name");
        $centers=[];$specialties=[];$doctors=[];
        foreach ($q->fetchAll() as $row) {
            $centers[$row['center_id']]=['id'=>$row['center_id'],'name'=>$row['center_name']];
            $specialties[$row['specialty_id']]=['id'=>$row['specialty_id'],'name'=>$row['specialty_name']];
            $doctors[$row['doctor_id']]=['id'=>$row['doctor_id'],'name'=>$row['doctor_name']];
        }
        return ['centers'=>array_values($centers),'specialties'=>array_values($specialties),'doctors'=>array_values($doctors)];
    }

    public static function selection(AccessPolicy $policy,int $slotId): array
    {
        if (!$policy->allows('appointment.book')) throw new BookingFailure('No tienes permiso para reservar.',403);
        $q=Database::connection()->prepare('SELECT '.self::FIELDS.self::JOINS.' WHERE '.self::ELIGIBLE.' AND sl.id=?');
        $q->execute([$policy->userId(),$slotId]);$row=$q->fetch();
        if (!$row) throw new BookingFailure('El cupo ya no está disponible. Consulta otras opciones.',404);
        return self::localRows([$row])[0];
    }

    // CITA-01 · Reserva con transacción
    // Revalida la sesión y el permiso, bloquea los registros necesarios y comprueba el cupo. Si
    // la misma cuenta ya tiene esa reserva confirmada, devuelve su ID.
    public static function reserve(AccessPolicy $policy,int $slotId): int
    {
        if (!$policy->allows('appointment.book')) throw new BookingFailure('No tienes permiso para reservar.',403);
        $pdo=Database::connection();$userId=$policy->userId();
        $pdo->beginTransaction();
        try {
            // Serializar las reservas de una misma persona y revalidar su sesión.
            $q=$pdo->prepare('SELECT id,active,auth_version,must_change_password FROM usuarios WHERE id=? FOR UPDATE');
            $q->execute([$userId]);$account=$q->fetch();
            if (!$account || (int)$account['active']!==1 || (int)$account['must_change_password']!==0
                || (int)$account['auth_version']!==(int)($_SESSION['auth']['auth_version']??-1)) {
                throw new BookingFailure('La sesión ya no permite reservar. Vuelve a iniciar sesión.',403);
            }
            // Una lectura con bloqueo revisa el permiso actual y evita revocarlo a mitad del alta.
            $q=$pdo->prepare("SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id=ur.role_id
                JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id
                WHERE ur.user_id=? AND r.code='PATIENT' AND p.code='appointment.book' AND rp.scope='SELF' LOCK IN SHARE MODE");
            $q->execute([$userId]);
            if (!$q->fetchColumn()) throw new BookingFailure('No tienes permiso vigente para reservar.',403);

            $q=$pdo->prepare('SELECT a.doctor_user_id FROM slots sl JOIN agenda_sessions ses ON ses.id=sl.session_id JOIN medical_agendas a ON a.id=ses.agenda_id WHERE sl.id=?');
            $q->execute([$slotId]);$doctor=$q->fetchColumn();
            if ($doctor===false) throw new BookingFailure('El cupo no está disponible.',409);
            // Mismo candado médico utilizado por los validadores existentes de MariaDB.
            $q=$pdo->prepare('SELECT user_id FROM doctors WHERE user_id=? FOR UPDATE');$q->execute([$doctor]);
            if (!$q->fetchColumn()) throw new BookingFailure('El cupo no está disponible.',409);
            $q=$pdo->prepare('SELECT id FROM slots WHERE id=? FOR UPDATE');$q->execute([$slotId]);
            if (!$q->fetchColumn()) throw new BookingFailure('El cupo no está disponible.',409);

            // Repetir el mismo POST no duplica una reserva ya confirmada por esta cuenta.
            $q=$pdo->prepare("SELECT id FROM appointments WHERE active_slot_id=? AND patient_id=? FOR UPDATE");
            $q->execute([$slotId,$userId]);$existing=$q->fetchColumn();
            if ($existing!==false) { $pdo->commit();return (int)$existing; }

            $q=$pdo->prepare('SELECT sl.id'.self::JOINS.' WHERE '.self::ELIGIBLE.' AND sl.id=? LOCK IN SHARE MODE');
            $q->execute([$userId,$slotId]);
            if (!$q->fetchColumn()) throw new BookingFailure('El cupo ya no está disponible o coincide con otra cita tuya.',409);
            $q=$pdo->prepare("INSERT INTO appointments(patient_id,slot_id,status,created_by) VALUES(?,?,'CONFIRMADA',?)");
            $q->execute([$userId,$slotId,$userId]);$id=(int)$pdo->lastInsertId();
            // El trigger existente genera el historial dentro de esta misma transacción.
            Audit::record($pdo,$userId,'APPOINTMENT_BOOK','appointments',(string)$id);
            $pdo->commit();return $id;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($error instanceof \PDOException) {
                $code=(int)($error->errorInfo[1]??0);
                if (in_array($code,[1062,1205,1213,1644],true)) {
                    throw new BookingFailure('No se pudo confirmar el cupo. Actualiza la disponibilidad y vuelve a intentarlo.',409);
                }
            }
            throw $error;
        }
    }

    private static function localRows(array $rows): array
    {
        foreach ($rows as &$row) {
            $row['start_local']=ModuleService::localTime($row['starts_at']);
            $row['end_local']=ModuleService::localTime($row['ends_at']);
        }
        return $rows;
    }
}
