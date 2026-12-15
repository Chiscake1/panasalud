<?php
declare(strict_types=1);
namespace Panasalud;

final class AppointmentController
{
    public static function dispatch(string $method,string $path): void
    {
        if (!in_array($path,['/patient/availability','/patient/book','/patient/booking-confirmation'],true)) return;
        $user=AuthService::currentUser();
        if (!$user || APP_PORTAL!=='patient' || ($_SESSION['auth']['portal']??'')!=='patient' || !in_array('PATIENT',$user['roles'],true)) {
            \redirect_to('/patient/login');
        }
        if ((int)$user['must_change_password']!==0) \redirect_to('/patient/home');
        try {
            $policy=new AccessPolicy($user);
            $permission=$path==='/patient/booking-confirmation'?'appointment.view':'appointment.book';
            if (!$policy->allows($permission)) {
                Audit::record(Database::connection(),(int)$user['id'],'BOOKING_ACCESS','appointments',null,'DENIED');
                throw new BookingFailure('Tu cuenta no está autorizada para esta operación.',403);
            }
            $allowed=$path==='/patient/book'?['GET','POST']:['GET'];
            if (!in_array($method,$allowed,true)) {
                header('Allow: '.implode(', ',$allowed));throw new BookingFailure('Método no permitido.',405);
            }
            $common=['authSession'=>true,'widePage'=>true,'moduleLinks'=>$policy->navigation()];
            if ($path==='/patient/availability') {
                $filters=AppointmentService::filters($_GET);
                $data=AppointmentService::availability($policy,$filters);
                \render_page('appointment_availability',$common+$data+AppointmentService::catalogs()+[
                    'title'=>'Reservar cita','filters'=>$filters,
                    'today'=>(new \DateTimeImmutable('today',new \DateTimeZone('America/Panama')))->format('Y-m-d'),
                    'lastDay'=>(new \DateTimeImmutable('today',new \DateTimeZone('America/Panama')))->modify('+90 days')->format('Y-m-d'),
                ]);
            }
            if ($path==='/patient/book') {
                if ($method==='POST') {
                    \require_csrf();
                    if ($_GET || array_diff(array_keys($_POST),['_csrf','slot_id'])) throw new BookingFailure('La solicitud contiene campos no admitidos.',400);
                    $slotId=AppointmentService::positiveId($_POST['slot_id']??null);
                    $id=AppointmentService::reserve($policy,$slotId);
                    \redirect_to('/patient/booking-confirmation?id='.$id);
                }
                if (array_diff(array_keys($_GET),['slot_id'])) throw new BookingFailure('Parámetros no admitidos.',400);
                $slotId=AppointmentService::positiveId($_GET['slot_id']??null);
                $row=AppointmentService::selection($policy,$slotId);
                \render_page('appointment_confirm',$common+['title'=>'Confirmar cita','slot'=>$row]);
            }
            if (array_diff(array_keys($_GET),['id'])) throw new BookingFailure('Parámetros no admitidos.',400);
            $id=AppointmentService::positiveId($_GET['id']??null);
            $rows=ModuleService::appointmentRows($policy,$id);
            if (!$rows) throw new BookingFailure('La cita no está disponible.',404);
            \render_page('appointment_result',$common+['title'=>'Tu cita','appointment'=>$rows[0]]);
        } catch (BookingFailure $error) {
            http_response_code(in_array($error->getCode(),[400,403,404,405,409],true)?$error->getCode():400);
            \render_page('error',['title'=>'No se pudo completar la operación','message'=>$error->getMessage(),'authSession'=>true]);
        }
    }
}
