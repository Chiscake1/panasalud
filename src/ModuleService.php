<?php
declare(strict_types=1);
namespace Panasalud;

final class ModuleService
{
    public static function appointmentRows(AccessPolicy $policy, ?int $id): array
    {
        [$predicate,$values]=$policy->agendaPredicate('appointment.view');
        $where=$predicate;
        if ($id !== null) { $where.=' AND ap.id=?'; $values[]=$id; }
        $q=Database::connection()->prepare(
            "SELECT ap.id, pu.display_name AS patient_name, du.display_name AS doctor_name,
                    c.name AS center_name, sp.name AS specialty_name,
                    sl.starts_at, sl.ends_at, ap.status
             FROM appointments ap
             JOIN patients pt ON pt.user_id=ap.patient_id
             JOIN usuarios pu ON pu.id=pt.user_id
             JOIN slots sl ON sl.id=ap.slot_id
             JOIN agenda_sessions ses ON ses.id=sl.session_id
             JOIN medical_agendas a ON a.id=ses.agenda_id
             JOIN usuarios du ON du.id=a.doctor_user_id
             JOIN centers c ON c.id=a.center_id AND c.active=1
             JOIN specialties sp ON sp.id=a.specialty_id
             WHERE $where ORDER BY sl.starts_at,ap.id LIMIT 200"
        );
        $q->execute($values); $rows=$q->fetchAll();
        foreach ($rows as &$row) {
            $row['start_local']=self::localTime($row['starts_at']);
            $row['end_local']=self::localTime($row['ends_at']);
        }
        return $rows;
    }

    public static function agendaRows(AccessPolicy $policy, ?int $id): array
    {
        [$where,$values]=$policy->agendaPredicate('agenda.view');
        if ($id !== null) { $where.=' AND sl.id=?'; $values[]=$id; }
        $q=Database::connection()->prepare(
            "SELECT sl.id, du.display_name AS doctor_name, c.name AS center_name,
                    sp.name AS specialty_name, sl.starts_at,sl.ends_at,
                    CASE WHEN ap.id IS NOT NULL THEN 'OCUPADO'
                         WHEN a.active=0 OR ses.active=0 OR sl.state='BLOCKED' THEN 'BLOQUEADO'
                         WHEN sl.starts_at<=UTC_TIMESTAMP() THEN 'FINALIZADO'
                         ELSE 'DISPONIBLE' END AS availability,
                    ap.id AS appointment_id, pu.display_name AS patient_name
             FROM slots sl JOIN agenda_sessions ses ON ses.id=sl.session_id
             JOIN medical_agendas a ON a.id=ses.agenda_id
             JOIN usuarios du ON du.id=a.doctor_user_id
             JOIN centers c ON c.id=a.center_id AND c.active=1
             JOIN specialties sp ON sp.id=a.specialty_id
             LEFT JOIN appointments ap ON ap.active_slot_id=sl.id
             LEFT JOIN usuarios pu ON pu.id=ap.patient_id
             WHERE $where ORDER BY sl.starts_at,sl.id LIMIT 200"
        );
        $q->execute($values); $rows=$q->fetchAll();
        foreach ($rows as &$row) {
            $row['start_local']=self::localTime($row['starts_at']);
            $row['end_local']=self::localTime($row['ends_at']);
        }
        return $rows;
    }

    public static function resourceRows(AccessPolicy $policy, ?int $id): array
    {
        $centers=$policy->centers(['resource.view']);
        if (!$centers) return [];
        $where='r.center_id IN('.implode(',',array_fill(0,count($centers),'?')).')';
        if ($id !== null) { $where.=' AND r.id=?';$centers[]=$id; }
        $q=Database::connection()->prepare(
            "SELECT r.id,c.name AS center_name,r.code,r.name,r.type,
                    CASE WHEN r.requires_approval=1 THEN 'Sí' ELSE 'No' END AS approval,
                    CASE WHEN r.active=1 THEN 'Activo' ELSE 'Inactivo' END AS availability
             FROM resources r JOIN centers c ON c.id=r.center_id AND c.active=1
             WHERE $where ORDER BY c.name,r.code LIMIT 200"
        );
        $q->execute($centers);return $q->fetchAll();
    }

    public static function coordinationRows(AccessPolicy $policy): array
    {
        $centers=$policy->centers(['coordination.manage']);
        if (!$centers) return [];
        $q=Database::connection()->prepare(
            'SELECT c.id,c.name AS center_name,
             (SELECT COUNT(*) FROM medical_agendas a WHERE a.center_id=c.id AND a.active=1) AS agendas,
             (SELECT COUNT(*) FROM appointments ap JOIN slots sl ON sl.id=ap.slot_id
              JOIN agenda_sessions ses ON ses.id=sl.session_id
              JOIN medical_agendas a ON a.id=ses.agenda_id
              WHERE a.center_id=c.id AND ap.status=\'CONFIRMADA\') AS appointments
             FROM centers c WHERE c.active=1 AND c.id IN('.implode(',',array_fill(0,count($centers),'?')).') ORDER BY c.name'
        );
        $q->execute($centers);return $q->fetchAll();
    }

    public static function auditRows(AccessPolicy $policy, ?int $id): array
    {
        if (!$policy->allows('audit.view')) throw new \LogicException('Audit permission required.');
        $q=Database::connection()->prepare(
            "SELECT ev.id,COALESCE(u.display_name,'Sistema / cuenta retirada') AS actor,
                    ev.action,ev.object_type,ev.object_id,ev.result,ev.occurred_at
             FROM audit_events ev LEFT JOIN usuarios u ON u.id=ev.actor_user_id"
             .($id !== null ? ' WHERE ev.id=?' : '').' ORDER BY ev.id DESC LIMIT 100'
        );
        $q->execute($id !== null ? [$id] : []);$rows=$q->fetchAll();
        foreach ($rows as &$row) $row['local_time']=self::localTime($row['occurred_at']);
        return $rows;
    }

    public static function localTime(string $utc): string
    {
        return (new \DateTimeImmutable($utc,new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('America/Panama'))->format('d/m/Y H:i');
    }
}
