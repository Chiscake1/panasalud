<?php
declare(strict_types=1);
namespace Panasalud;
use PDO;
final class RegistryService {
    public static function validateIdentity(array $input): array {
        $d=[]; $errors=[];
        foreach (['first_names','last_names'] as $key) {
            $d[$key]=preg_replace('/\s+/u',' ',trim((string)($input[$key]??'')))??'';
            if ($d[$key]==='' || strlen($d[$key])>120 || !preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .’'\-]*$/u",$d[$key])) $errors[]='Escribe nombres y apellidos válidos.';
        }
        $d['display_name']=$d['first_names'].' '.$d['last_names'];
        if (strlen($d['display_name'])>120) $errors[]='El nombre completo no puede exceder 120 bytes.';
        $d['document_type']=(string)($input['document_type']??'');
        $d['issuing_country']=strtoupper(trim((string)($input['issuing_country']??'')));
        if ($d['document_type']==='CEDULA') $d['issuing_country']='PA';
        $d['document_number']=strtoupper(preg_replace('/[\s-]+/','',trim((string)($input['document_number']??'')))??'');
        if ($d['document_type']==='CEDULA') $d['document_number']=strtoupper(preg_replace('/\s+/','',trim((string)($input['document_number']??'')))??'');
        if (!in_array($d['document_type'],['CEDULA','PASAPORTE'],true) || !preg_match('/^[A-Z]{2}$/',$d['issuing_country']) || (strlen($d['document_number'])>30 || !preg_match('/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/',$d['document_number']))) $errors[]='Escribe un documento y país emisor válidos.';
        $d['birth_date']=trim((string)($input['birth_date']??''));
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$d['birth_date']);
        if (!$date || $date->format('Y-m-d')!==$d['birth_date'] || $date>new \DateTimeImmutable('today')) $errors[]='La fecha de nacimiento no es válida.';
        return $errors ? ['errors'=>array_values(array_unique($errors))] : $d;
    }
    public static function validateInput(array $input): array {
        $d=self::validateIdentity($input);
        if (isset($d['errors'])) return $d;
        $errors=[];
        $d['email']=Security::normalizedIdentifier((string)($input['email']??''));
        if (!filter_var($d['email'],FILTER_VALIDATE_EMAIL) || strlen($d['email'])>254 || $d['email']!==Security::normalizedIdentifier((string)($input['email_confirm']??''))) $errors[]='Revisa el correo y su confirmación.';
        $d['phone']=trim((string)($input['phone']??''));
        if ($d['phone']!=='' && !preg_match('/^[+0-9 ()-]{7,25}$/',$d['phone'])) $errors[]='El teléfono no es válido.';
        $d['password']=(string)($input['password']??'');
        $errors=array_merge($errors,Security::passwordErrors($d['password']));
        if ($d['password']!==(string)($input['password_confirm']??'')) $errors[]='Las contraseñas no coinciden.';
        foreach (['role','roles','rol','role_id','rol_id','user_roles','active','must_change_password','is_admin'] as $forbidden) {
            if (array_key_exists($forbidden,$input)) $errors[]='El registro público permite únicamente cuentas de paciente.';
        }
        return $errors ? ['errors'=>array_values(array_unique($errors))] : $d;
    }
    public static function findForRegistration(PDO $pdo,array $d): array|false {
        $q=$pdo->prepare('SELECT id FROM patient_registry WHERE document_type=? AND issuing_country=? AND document_number=? AND first_names=? AND last_names=? AND birth_date=? AND active=1 AND claimed_user_id IS NULL FOR UPDATE');
        $q->execute([$d['document_type'],$d['issuing_country'],$d['document_number'],$d['first_names'],$d['last_names'],$d['birth_date']]);
        return $q->fetch();
    }
    public static function findForStaff(PDO $pdo,array $d): array|false {
        $q=$pdo->prepare('SELECT id,claimed_user_id FROM patient_registry WHERE document_type=? AND issuing_country=? AND document_number=? AND first_names=? AND last_names=? AND birth_date=? AND active=1 FOR UPDATE');
        $q->execute([$d['document_type'],$d['issuing_country'],$d['document_number'],$d['first_names'],$d['last_names'],$d['birth_date']]);
        return $q->fetch();
    }
}
