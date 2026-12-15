<?php
declare(strict_types=1);
namespace Panasalud;
use PDO;

final class OperationService
{
    public const ACTIONS=[
        'CANCEL'=>['appointment.cancel.own','Cancelar cita'],
        'RESCHEDULE'=>['appointment.reschedule.own','Reprogramar cita'],
        'REQUEST_CANCEL'=>['cancellation.request','Solicitar cancelación'],
        'COMPLETE'=>['appointment.attendance.record','Registrar atención completada'],
        'NO_SHOW'=>['appointment.attendance.record','Registrar inasistencia'],
    ];
    public static function reason(mixed $value,int $max=240): string
    {
        if (!is_string($value)) throw new BookingFailure('Indica un motivo válido.',400);
        $value=trim($value);$length=preg_match_all('/./us',$value);
        if ($length===false || $length<10 || $length>$max || preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new BookingFailure('Escribe un motivo de 10 a '.$max.' caracteres.',400);
        return $value;
    }
    public static function actionName(mixed $value): string
    {
        if (!is_string($value) || !isset(self::ACTIONS[$value])) throw new BookingFailure('Operación no válida.',400);
        return $value;
    }
    public static function appointment(AccessPolicy $policy,int $id,string $permission): array
    {
        [$where,$values]=$policy->agendaPredicate($permission);$values[]=$id;
        $q=Database::connection()->prepare("SELECT ap.id,ap.patient_id,ap.status,sl.id AS slot_id,sl.starts_at,sl.ends_at,a.id AS agenda_id,
            du.display_name AS doctor_name,pu.display_name AS patient_name,c.name AS center_name,sp.name AS specialty_name
            FROM appointments ap JOIN slots sl ON sl.id=ap.slot_id JOIN agenda_sessions ses ON ses.id=sl.session_id
            JOIN medical_agendas a ON a.id=ses.agenda_id JOIN usuarios du ON du.id=a.doctor_user_id
            JOIN usuarios pu ON pu.id=ap.patient_id JOIN centers c ON c.id=a.center_id AND c.active=1 JOIN specialties sp ON sp.id=a.specialty_id
            WHERE ($where) AND ap.id=?");
        $q->execute($values);$row=$q->fetch();
        if (!$row) throw new BookingFailure('La cita no está disponible dentro de tu ámbito autorizado.',404);
        $row['start_local']=ModuleService::localTime($row['starts_at']);$row['end_local']=ModuleService::localTime($row['ends_at']);
        return $row;
    }
    public static function targets(array $appointment): array
    {
        $q=Database::connection()->prepare("SELECT sl.id,sl.starts_at,sl.ends_at FROM slots sl
            JOIN agenda_sessions ses ON ses.id=sl.session_id JOIN medical_agendas a ON a.id=ses.agenda_id
            WHERE a.id=? AND a.active=1 AND ses.active=1 AND sl.state='ENABLED' AND sl.starts_at>UTC_TIMESTAMP()
            AND sl.starts_at<UTC_TIMESTAMP()+INTERVAL 90 DAY
            AND NOT EXISTS(SELECT 1 FROM appointments ap WHERE ap.active_slot_id=sl.id)
            AND NOT EXISTS(SELECT 1 FROM appointments own JOIN slots os ON os.id=own.slot_id
                WHERE own.patient_id=? AND own.status='CONFIRMADA' AND own.id<>?
                AND os.starts_at<sl.ends_at AND sl.starts_at<os.ends_at)
            ORDER BY sl.starts_at,sl.id LIMIT 200");
        $q->execute([$appointment['agenda_id'],$appointment['patient_id'],$appointment['id']]);$rows=$q->fetchAll();
        foreach ($rows as &$row) $row['label']=ModuleService::localTime($row['starts_at']).' — '.ModuleService::localTime($row['ends_at']);
        return $rows;
    }
    // CANC-02 · Delegación de la operación
    // Delega la decisión en la rutina de citas con el actor, la versión de sesión y los datos
    // de la operación. El servicio enlaza estos valores en la llamada PDO.
    public static function perform(AccessPolicy $policy,int $id,string $action,int $target,string $reason): int
    {
        return self::call('ps_appointment_action',[$policy->userId(),self::version(),APP_PORTAL,$id,$action,$target,$reason]);
    }
    private static function version(): int { return (int)($_SESSION['auth']['auth_version']??-1); }
    private static function call(string $procedure,array $values): int
    {
        $pdo=Database::connection();
        if ($pdo->inTransaction()) throw new \LogicException('Standalone transaction required.');
        try {
            // El nombre de procedimiento es una constante del servidor, nunca un campo del formulario.
            $q=$pdo->prepare('CALL '.$procedure.'('.implode(',',array_fill(0,count($values),'?')).')');
            $q->execute($values);$row=$q->fetch();$q->closeCursor();
            return (int)($row['result_id']??0);
        } catch (\PDOException $e) {
            $code=(int)($e->errorInfo[1]??0);$detail=(string)($e->errorInfo[2]??'');
            if ($code===1644) {
                foreach ([
                    'APP_SESSION'=>['La sesión cambió. Vuelve a iniciar sesión.',403],
                    'APP_SCOPE'=>['El registro no está disponible dentro de tu ámbito autorizado.',404],
                    'APP_SELF_APPROVAL'=>['No puedes revisar una solicitud creada por tu propia cuenta.',403],
                    'APP_REASON'=>['Revisa el motivo indicado.',400],
                    'APP_INPUT'=>['Operación no válida.',400],
                    'APP_NOT_FINISHED'=>['La asistencia se registra cuando termina el horario de la cita.',409],
                    'APP_NOT_FUTURE'=>['La operación requiere una cita o un cupo futuro.',409],
                    'APP_TARGET'=>['Elige otro cupo de la misma agenda.',409],
                    'APP_OCCUPIED'=>['El cupo tiene una cita confirmada y no puede bloquearse.',409],
                ] as $key=>[$message,$status]) if (str_contains($detail,$key)) throw new BookingFailure($message,$status);
                throw new BookingFailure('La operación ya no es válida o el horario entra en conflicto. Consulta el estado actual.',409);
            }
            if (in_array($code,[1062,1205,1213],true)) throw new BookingFailure('Otro cambio coincidió con esta operación. Consulta el estado actual y vuelve a intentarlo.',409);
            throw $e;
        }
    }
    public static function requests(AccessPolicy $policy): array
    {
        [$requestWhere,$requestValues]=$policy->agendaPredicate('cancellation.request');
        [$viewWhere,$viewValues]=$policy->agendaPredicate('cancellation.view');
        [$approveWhere,$approveValues]=$policy->agendaPredicate('cancellation.approve');
        $q=Database::connection()->prepare("SELECT cr.id,cr.appointment_id,cr.reason,cr.status,cr.requested_by,cr.review_reason,
            pu.display_name AS patient_name,du.display_name AS doctor_name,c.name AS center_name,
            ru.display_name AS requester_name,sl.starts_at
            FROM cancellation_requests cr JOIN appointments ap ON ap.id=cr.appointment_id
            JOIN slots sl ON sl.id=ap.slot_id JOIN agenda_sessions ses ON ses.id=sl.session_id JOIN medical_agendas a ON a.id=ses.agenda_id
            JOIN centers c ON c.id=a.center_id AND c.active=1 JOIN usuarios pu ON pu.id=ap.patient_id
            JOIN usuarios du ON du.id=a.doctor_user_id JOIN usuarios ru ON ru.id=cr.requested_by
            WHERE ($requestWhere) OR ($viewWhere) OR ($approveWhere) ORDER BY (cr.status='PENDIENTE') DESC,cr.id DESC LIMIT 200");
        $q->execute([...$requestValues,...$viewValues,...$approveValues]);$rows=$q->fetchAll();
        foreach ($rows as &$row) {
            $row['start_local']=ModuleService::localTime($row['starts_at']);
            // Se comprueba por registro; tener otro rol no amplía los centros de aprobación.
            try {self::appointment($policy,(int)$row['appointment_id'],'cancellation.approve');$row['canReview']=$row['status']==='PENDIENTE' && (int)$row['requested_by']!==$policy->userId();}
            catch (BookingFailure) {$row['canReview']=false;}
        }
        return $rows;
    }
    public static function history(AccessPolicy $policy,int $id): array
    {
        self::appointment($policy,$id,'appointment.view');
        $q=Database::connection()->prepare("SELECT h.old_status,h.new_status,h.reason,h.changed_at,COALESCE(u.display_name,'Sistema') AS actor
            FROM appointment_status_history h LEFT JOIN usuarios u ON u.id=h.changed_by WHERE h.appointment_id=? ORDER BY h.id");
        $q->execute([$id]);return $q->fetchAll();
    }
    public static function related(AccessPolicy $policy,int $id): array
    {
        self::appointment($policy,$id,'appointment.view');
        $q=Database::connection()->prepare('SELECT original_id,replacement_id FROM appointment_reschedules WHERE original_id=? OR replacement_id=?');
        $q->execute([$id,$id]);return $q->fetchAll();
    }
    public static function scheduleData(AccessPolicy $policy): array
    {
        $pdo=Database::connection();
        $createCenters = $policy->centers(['schedule.manage']);
        $centerParameters = $createCenters
            ? implode(',', array_fill(0, count($createCenters), '?'))
            : 'NULL';
        $contexts=$pdo->prepare("SELECT DISTINCT u.id AS doctor_id,u.display_name,sp.id AS specialty_id,sp.name AS specialty_name,c.id AS center_id,c.name AS center_name
            FROM doctors d JOIN usuarios u ON u.id=d.user_id AND u.active=1
            JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.code='DOCTOR'
            JOIN user_role_centers uc ON uc.user_id=ur.user_id AND uc.role_id=ur.role_id
            JOIN centers c ON c.id=uc.center_id AND c.active=1 JOIN doctor_specialties ds ON ds.doctor_user_id=d.user_id
            JOIN specialties sp ON sp.id=ds.specialty_id AND sp.active=1
            WHERE c.id IN ($centerParameters) ORDER BY u.display_name,c.name,sp.name");
        $contexts->execute($createCenters);
        [$slotPredicate, $slotValues] = $policy->agendaPredicate('slot.enable');
        $slots=$pdo->prepare("SELECT sl.id,sl.starts_at,sl.ends_at,sl.state,sl.block_reason,ap.id AS appointment_id,
            u.display_name AS doctor_name,c.name AS center_name,sp.name AS specialty_name FROM slots sl
            JOIN agenda_sessions ses ON ses.id=sl.session_id JOIN medical_agendas a ON a.id=ses.agenda_id
            JOIN usuarios u ON u.id=a.doctor_user_id JOIN centers c ON c.id=a.center_id JOIN specialties sp ON sp.id=a.specialty_id
            LEFT JOIN appointments ap ON ap.active_slot_id=sl.id
            WHERE sl.starts_at>UTC_TIMESTAMP() AND c.active=1 AND $slotPredicate
            ORDER BY sl.starts_at,sl.id LIMIT 200");
        $slots->execute($slotValues);
        return ['contexts'=>$contexts->fetchAll(),'slots'=>$slots->fetchAll()];
    }
    public static function schedule(AccessPolicy $policy,array $in): int
    {
        $action=$in['operation']??'';
        if (!is_string($action) || !in_array($action,['CREATE','BLOCK','ENABLE'],true)) throw new BookingFailure('Operación no válida.',400);
        $permission=$action==='CREATE'?'schedule.manage':'slot.enable';
        if (!$policy->allows($permission)) throw new BookingFailure('No tienes permiso para gestionar estos horarios.',403);
        $reason=self::reason($in['reason']??null,120);
        $doctor=$specialty=$center=$slot=$minutes=0;$start=$end=null;
        if ($action==='CREATE') {
            $context=$in['context']??null;
            if (!is_string($context) || !preg_match('/^([1-9][0-9]{0,9}):([1-9][0-9]{0,9}):([1-9][0-9]{0,9})$/D',$context,$m)) throw new BookingFailure('Selecciona un médico, centro y especialidad válidos.',400);
            [$doctor,$specialty,$center]=array_map(static fn($v)=>AppointmentService::positiveId($v),array_slice($m,1));
            $minutes=AppointmentService::positiveId($in['minutes']??null);
            foreach (['starts_at','ends_at'] as $field) {
                $value=$in[$field]??null;
                if (!is_string($value)) throw new BookingFailure('Fecha y hora no válidas.',400);
                $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new \DateTimeZone('America/Panama'));
                if (!$date || $date->format('Y-m-d\TH:i')!==$value) throw new BookingFailure('Fecha y hora no válidas.',400);
                $value=$date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                if ($field==='starts_at') $start=$value; else $end=$value;
            }
        } else $slot=AppointmentService::positiveId($in['slot_id']??null);
        return self::call('ps_schedule_action',[$policy->userId(),self::version(),$action,$doctor,$specialty,$center,$start,$end,$minutes,$slot,$reason]);
    }
}
