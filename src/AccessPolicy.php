<?php
declare(strict_types=1);
namespace Panasalud;

/** Request-local policy. Identity and portal always come from the verified session. */
final class AccessPolicy
{
    private array $permissions;
    public function __construct(private array $user)
    {
        if (!in_array(APP_PORTAL, ['patient','staff'], true)
            || ($_SESSION['auth']['portal'] ?? '') !== APP_PORTAL
            || (int)($_SESSION['auth']['user_id'] ?? 0) !== (int)$user['id']
            || (int)$user['must_change_password'] !== 0) {
            throw new \LogicException('Verified portal identity required.');
        }
        $q = Database::connection()->prepare(
            'SELECT permission_code, role_code, scope, center_id
             FROM v_user_permissions WHERE user_id=?'
        );
        $q->execute([$user['id']]);
        $this->permissions = $q->fetchAll();
    }

    public function userId(): int { return (int)$this->user['id']; }

    // PERM-01 · Roles y alcance
    // Cruza los permisos de la cuenta con la combinación de rol y alcance que admite la
    // aplicación. CENTER y ASSIGNED requieren un centro válido.
    public function contexts(string $permission): array
    {
        // Explicit role/scope contracts prevent PATIENT rights leaking into staff access
        // and prevent an accidental GLOBAL grant from broadening medical access.
        $contracts = [
            'appointment.view'=>APP_PORTAL === 'patient'
                ? ['PATIENT'=>'SELF'] : ['DOCTOR'=>'ASSIGNED','SECRETARY'=>'CENTER'],
            'appointment.book'=>APP_PORTAL === 'patient' ? ['PATIENT'=>'SELF'] : [],
            'appointment.cancel.own'=>APP_PORTAL === 'patient' ? ['PATIENT'=>'SELF'] : [],
            'appointment.reschedule.own'=>APP_PORTAL === 'patient' ? ['PATIENT'=>'SELF'] : [],
            'cancellation.request'=>['DOCTOR'=>'ASSIGNED','SECRETARY'=>'CENTER'],
            'appointment.attendance.record'=>['DOCTOR'=>'ASSIGNED'],
            'schedule.manage'=>['CENTER_ADMIN'=>'CENTER'],
            'slot.enable'=>['CENTER_ADMIN'=>'CENTER'],
            'agenda.view'=>['DOCTOR'=>'ASSIGNED','SECRETARY'=>'CENTER'],
            'coordination.manage'=>['SECRETARY'=>'CENTER','CENTER_ADMIN'=>'CENTER'],
            'cancellation.view'=>['CENTER_ADMIN'=>'CENTER'],
            'cancellation.approve'=>['DIRECTOR'=>'CENTER'],
            'resource.view'=>['CENTER_ADMIN'=>'CENTER','DIRECTOR'=>'CENTER'],
            'audit.view'=>['APP_ADMIN'=>'GLOBAL'],
            'catalog.manage'=>['APP_ADMIN'=>'GLOBAL'],
            'user.manage'=>['APP_ADMIN'=>'CENTER'],
            'role.manage'=>['APP_ADMIN'=>'CENTER'],
            'staff.request.review'=>['DIRECTOR'=>'CENTER'],
        ];
        if (APP_PORTAL === 'patient' && !in_array($permission,['appointment.view','appointment.book','appointment.cancel.own','appointment.reschedule.own'],true)) return [];
        $expected = $contracts[$permission] ?? [];
        return array_values(array_filter($this->permissions, static fn(array $p): bool =>
            $p['permission_code'] === $permission
            && isset($expected[$p['role_code']])
            && $expected[$p['role_code']] === $p['scope']
            && (!in_array($p['scope'], ['CENTER','ASSIGNED'], true) || (int)$p['center_id'] > 0)
        ));
    }

    public function allows(string $permission): bool { return $this->contexts($permission) !== []; }

    /** SQL pieces contain only application-owned aliases and bound placeholders. */
    public function agendaPredicate(string $permission): array
    {
        $clauses=[]; $values=[];
        foreach ($this->contexts($permission) as $p) {
            if ($p['scope'] === 'ASSIGNED') {
                $clauses[]='(a.doctor_user_id=? AND a.center_id=?)';
                array_push($values, $this->userId(), (int)$p['center_id']);
            } elseif ($p['scope'] === 'CENTER') {
                $clauses[]='a.center_id=?'; $values[]=(int)$p['center_id'];
            } elseif ($p['scope'] === 'SELF' && APP_PORTAL === 'patient') {
                $clauses[]='ap.patient_id=?'; $values[]=$this->userId();
            }
        }
        return [$clauses ? '('.implode(' OR ', $clauses).')' : '0=1', $values];
    }

    public function centers(array $permissions): array
    {
        $ids=[];
        foreach ($permissions as $permission) foreach ($this->contexts($permission) as $p) {
            if ($p['scope'] === 'CENTER') $ids[]=(int)$p['center_id'];
        }
        return array_values(array_unique($ids));
    }

    public function staffAdminCenters(): array
    {
        return array_values(array_intersect(
            $this->centers(['user.manage']),
            $this->centers(['role.manage'])
        ));
    }

    public function navigation(): array
    {
        if (APP_PORTAL === 'patient') {
            $links=[];
            if ($this->allows('appointment.book')) $links[]=['path'=>'/patient/availability','label'=>'Reservar cita'];
            if ($this->allows('appointment.view')) $links[]=['path'=>'/patient/appointments','label'=>'Mis citas'];
            return $links;
        }
        $links=[];
        foreach ([
            ['appointment.view','/staff/appointments','Citas del servicio'],
            ['agenda.view','/staff/agenda','Agenda médica'],
            ['schedule.manage','/staff/scheduling','Gestionar agendas y cupos'],
            ['resource.view','/staff/resources','Recursos y salas'],
            ['audit.view','/staff/audit','Auditoría'],
            ['staff.request.review','/staff/user-requests','Solicitudes de personal'],
            ['catalog.manage','/staff/administration','Administración'],
        ] as [$permission,$path,$label]) {
            if ($this->allows($permission)
                || ($permission === 'schedule.manage' && $this->allows('slot.enable'))) $links[]=['path'=>$path,'label'=>$label];
        }
        if ($this->allows('cancellation.request') || $this->allows('cancellation.view')
            || $this->allows('cancellation.approve'))
            $links[]=['path'=>'/staff/cancellations','label'=>'Solicitudes de cancelación'];
        if ($this->centers(['coordination.manage']))
            $links[]=['path'=>'/staff/coordination','label'=>'Coordinación del centro'];
        return $links;
    }
}
