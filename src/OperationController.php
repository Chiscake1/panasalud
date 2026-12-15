<?php
declare(strict_types=1);
namespace Panasalud;

final class OperationController
{
    public static function dispatch(string $method,string $path): void
    {
        if (!in_array($path,['/patient/appointment-action','/staff/appointment-action','/staff/cancellations','/staff/scheduling'],true)) return;
        $portal=str_starts_with($path,'/patient/')?'patient':'staff';$user=AuthService::currentUser();
        if (!$user || APP_PORTAL!==$portal || ($_SESSION['auth']['portal']??'')!==$portal
            || ($portal==='patient'?!in_array('PATIENT',$user['roles'],true):!array_intersect(STAFF_ROLES,$user['roles']))) \redirect_to('/'.$portal.'/login');
        if ((int)$user['must_change_password']!==0) \redirect_to('/'.$portal.'/home');
        try {
            $policy=new AccessPolicy($user);
            if (!in_array($method,['GET','POST'],true)) {header('Allow: GET, POST');throw new BookingFailure('Método no permitido.',405);}
            $common=['authSession'=>true,'widePage'=>true,'moduleLinks'=>$policy->navigation()];
            if ($method==='POST') {\require_csrf();if ($_GET) throw new BookingFailure('Parámetros no admitidos.',400);}
            if ($path==='/staff/scheduling') {
                if (!$policy->allows('schedule.manage') && !$policy->allows('slot.enable')) throw new BookingFailure('Tu cuenta no puede gestionar horarios.',403);
                if ($method==='POST') {
                    $allowed=($_POST['operation']??'')==='CREATE'?['_csrf','operation','context','starts_at','ends_at','minutes','reason']:['_csrf','operation','slot_id','reason'];
                    self::fields($_POST,$allowed);OperationService::schedule($policy,$_POST);\redirect_to('/staff/scheduling?done=1');
                }
                self::fields($_GET,['done']);
                \render_page('operation_scheduling',$common+OperationService::scheduleData($policy)+['title'=>'Gestionar agendas y cupos','done'=>($_GET['done']??'')==='1','canCreate'=>$policy->allows('schedule.manage'),'canEnable'=>$policy->allows('slot.enable')]);
            }
            // CANC-01 · Entrada de cancelaciones
            // Comprueba permiso para abrir la bandeja. Al decidir por POST, valida la confirmación y la
            // acción, y comprueba el permiso sobre la cita antes de llamar al servicio.
            if ($path==='/staff/cancellations') {
                if (!$policy->allows('cancellation.request') && !$policy->allows('cancellation.view')
                    && !$policy->allows('cancellation.approve')) throw new BookingFailure('Tu cuenta no puede consultar estas solicitudes.',403);
                if ($method==='POST') {
                    self::fields($_POST,['_csrf','appointment_id','request_id','operation','reason','confirmed']);
                    if (($_POST['confirmed']??'')!=='1') throw new BookingFailure('Confirma la decisión.',400);
                    $action=$_POST['operation']??null;
                    if (!is_string($action) || !in_array($action,['APPROVE_CANCEL','REJECT_CANCEL'],true)) throw new BookingFailure('Decisión no válida.',400);
                    $appointmentId = AppointmentService::positiveId($_POST['appointment_id'] ?? null);
                    OperationService::appointment($policy, $appointmentId, 'cancellation.approve');
                    OperationService::perform($policy, $appointmentId, $action,
                        AppointmentService::positiveId($_POST['request_id'] ?? null),
                        OperationService::reason($_POST['reason'] ?? null));
                    \redirect_to('/staff/cancellations?done=1');
                }
                self::fields($_GET,['done']);\render_page('operation_cancellations',$common+['title'=>'Solicitudes de cancelación','rows'=>OperationService::requests($policy),'done'=>($_GET['done']??'')==='1']);
            }
            $in=$method==='POST'?$_POST:$_GET;
            self::fields($in,$method==='POST'?['_csrf','id','operation','target_slot','reason','confirmed']:['id','operation']);
            $id=AppointmentService::positiveId($in['id']??null);$action=OperationService::actionName($in['operation']??null);
            [$permission,$title]=OperationService::ACTIONS[$action];
            $row=OperationService::appointment($policy,$id,$permission);
            if ($method==='POST') {
                if (($in['confirmed']??'')!=='1') throw new BookingFailure('Confirma la operación.',400);
                $target=$action==='RESCHEDULE'?AppointmentService::positiveId($in['target_slot']??null):0;
                $result=OperationService::perform($policy,$id,$action,$target,OperationService::reason($in['reason']??null));
                \redirect_to($action==='REQUEST_CANCEL'?'/staff/cancellations?done=1':'/'.$portal.'/appointments?id='.$result);
            }
            if ($row['status']!=='CONFIRMADA') throw new BookingFailure('La cita ya cambió de estado.',409);
            \render_page('operation_action',$common+['title'=>$title,'appointment'=>$row,'operation'=>$action,
                'targets'=>$action==='RESCHEDULE'?OperationService::targets($row):[]]);
        } catch (BookingFailure $e) {
            Audit::record(Database::connection(),(int)$user['id'],'OPERATION_DENIED','web',null,'DENIED');
            http_response_code(in_array($e->getCode(),[400,403,404,405,409],true)?$e->getCode():400);
            \render_page('error',['title'=>'No se pudo completar la operación','message'=>$e->getMessage(),'authSession'=>true]);
        }
    }
    private static function fields(array $in,array $allowed): void
    {
        if (array_diff(array_keys($in),$allowed)) throw new BookingFailure('La solicitud contiene campos no admitidos.',400);
    }
}
