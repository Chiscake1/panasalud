<?php
declare(strict_types=1);
namespace Panasalud;

final class ModuleController
{
    public static function dispatch(string $method, string $path): void
    {
        $routes=[
            '/patient/appointments'=>['patient','appointment.view','Mis citas','Consulta tus citas y sus datos de atención.','appointments'],
            '/staff/appointments'=>['staff','appointment.view','Citas del servicio','Consulta las citas dentro de tus asignaciones y centros autorizados.','appointments'],
            '/staff/agenda'=>['staff','agenda.view','Agenda médica','Consulta los cupos y las citas de tus agendas autorizadas.','agenda'],
            '/staff/resources'=>['staff','resource.view','Recursos y salas','Consulta los recursos de tus centros autorizados.','resources'],
            '/staff/coordination'=>['staff',null,'Coordinación del centro','Resumen de agendas y citas confirmadas de tus centros autorizados.','coordination'],
            '/staff/audit'=>['staff','audit.view','Auditoría','Consulta de los últimos eventos registrados.','audit'],
            '/staff/administration'=>['staff','catalog.manage','Administración','Consulta de catálogos y acceso a administración de cuentas.','administration'],
        ];
        if (!isset($routes[$path])) return;
        [$portal,$permission,$title,$description,$kind]=$routes[$path];
        $user=AuthService::currentUser();
        $validRole=$portal==='patient'
            ? ($user && in_array('PATIENT',$user['roles'],true))
            : ($user && array_intersect(STAFF_ROLES,$user['roles']));
        if (!$user || !$validRole || APP_PORTAL!==$portal || ($_SESSION['auth']['portal']??'')!==$portal) {
            \redirect_to('/'.$portal.'/login');
        }
        if ((int)$user['must_change_password']!==0) \redirect_to('/'.$portal.'/home');
        $policy=new AccessPolicy($user);
        $allowed=$kind==='coordination'
            ? (bool)$policy->centers(['coordination.manage'])
            : $policy->allows($permission);
        if (!$allowed) {
            Audit::record(Database::connection(),$policy->userId(),'MODULE_ACCESS',$kind,null,'DENIED');
            http_response_code(403);
            \render_page('error',['title'=>'Acceso denegado','message'=>'Tu cuenta no está autorizada para este módulo.','authSession'=>true]);
        }
        if ($method!=='GET') {
            header('Allow: GET'); http_response_code(405);
            \render_page('error',['title'=>'Operación no disponible','message'=>'Este módulo permite consultas.','authSession'=>true]);
        }
        $id=null;
        $supportsDetail=in_array($kind,['appointments','agenda','resources','audit'],true);
        if (array_diff(array_keys($_GET),$supportsDetail?['id']:[]) !== []
            || (isset($_GET['id']) && (!is_string($_GET['id'])
                || !preg_match('/^[1-9][0-9]{0,9}$/D',$_GET['id'])
                || (int)$_GET['id']>2147483647))) {
            http_response_code(400);
            \render_page('error',['title'=>'Solicitud no válida','message'=>'Revisa los parámetros de la consulta.','authSession'=>true]);
        }
        if (isset($_GET['id'])) $id=(int)$_GET['id'];
        $links=$policy->navigation();
        Audit::record(Database::connection(),$policy->userId(),'MODULE_VIEW',$kind,$id===null?null:(string)$id);
        if ($kind==='administration') {
            $pdo=Database::connection();
            \render_page('module_administration',[
                'title'=>$title,'authSession'=>true,'widePage'=>true,'moduleLinks'=>$links,
                'canManageUsers'=>AdminService::authorized($user),
                'centers'=>$pdo->query('SELECT code,name FROM centers WHERE active=1 ORDER BY name')->fetchAll(),
                'specialties'=>$pdo->query('SELECT name FROM specialties WHERE active=1 ORDER BY name')->fetchAll(),
            ]);
        }
        $columns=[]; $rows=[]; $usesTime=false;
        if ($kind==='appointments') {
            $rows=ModuleService::appointmentRows($policy,$id);$usesTime=true;
            $columns=['id'=>'Cita','start_local'=>'Inicio','end_local'=>'Fin','doctor_name'=>'Médico',
                'specialty_name'=>'Especialidad','center_name'=>'Centro','status'=>'Estado'];
            if ($portal==='staff') $columns=['id'=>'Cita','patient_name'=>'Paciente']+array_diff_key($columns,['id'=>true]);
        } elseif ($kind==='agenda') {
            $rows=ModuleService::agendaRows($policy,$id);$usesTime=true;
            $columns=['id'=>'Cupo','start_local'=>'Inicio','end_local'=>'Fin','doctor_name'=>'Médico',
                'center_name'=>'Centro','specialty_name'=>'Especialidad','availability'=>'Estado',
                'patient_name'=>'Paciente asignado'];
        } elseif ($kind==='resources') {
            $rows=ModuleService::resourceRows($policy,$id);
            $columns=['id'=>'Recurso','center_name'=>'Centro','code'=>'Código','name'=>'Nombre',
                'type'=>'Tipo','approval'=>'Requiere aprobación','availability'=>'Estado'];
        } elseif ($kind==='coordination') {
            $rows=ModuleService::coordinationRows($policy);
            $columns=['center_name'=>'Centro','agendas'=>'Agendas activas','appointments'=>'Citas confirmadas'];
        } elseif ($kind==='audit') {
            $rows=ModuleService::auditRows($policy,$id);$usesTime=true;
            $columns=['id'=>'Evento','local_time'=>'Fecha','actor'=>'Actor','action'=>'Acción',
                'object_type'=>'Objeto','object_id'=>'Referencia','result'=>'Resultado'];
        }
        if ($id !== null && !$rows) {
            Audit::record(Database::connection(),$policy->userId(),'MODULE_RECORD_DENIED',$kind,(string)$id,'DENIED');
            http_response_code(404);
            \render_page('error',['title'=>'Registro no disponible','message'=>'El registro no está disponible.','authSession'=>true]);
        }
        $appointmentActions=[];$appointmentHistory=[];$relatedAppointments=[];
        if ($kind==='appointments' && $id!==null && $rows) {
            $appointmentHistory=OperationService::history($policy,$id);$relatedAppointments=OperationService::related($policy,$id);
            if ($rows[0]['status']==='CONFIRMADA') foreach (OperationService::ACTIONS as $action=>[$perm,$label]) {
                if (!$policy->allows($perm)) continue;
                $past=in_array($action,['COMPLETE','NO_SHOW'],true);
                if ($past ? strtotime($rows[0]['ends_at'].' UTC')>time() : strtotime($rows[0]['starts_at'].' UTC')<=time()) continue;
                try {OperationService::appointment($policy,$id,$perm);$appointmentActions[]=['label'=>$label,'path'=>'/'.APP_PORTAL.'/appointment-action?id='.$id.'&operation='.$action];}
                catch (BookingFailure) {}
            }
        }
        \render_page('module_records',[
            'title'=>$title,'description'=>$description,'authSession'=>true,'widePage'=>true,
            'appointmentActions'=>$appointmentActions,'appointmentHistory'=>$appointmentHistory,'relatedAppointments'=>$relatedAppointments,
            'moduleLinks'=>$links,'rows'=>$rows,'columns'=>$columns,'usesTime'=>$usesTime,
            'detailPath'=>$supportsDetail?$path:null,'isDetail'=>$id!==null,
        ]);
    }
}
