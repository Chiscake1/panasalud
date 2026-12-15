<?php
declare(strict_types=1);
namespace Panasalud;
use PDO;
final class Audit {
    public static function record(PDO $pdo, ?int $actor, string $action, string $type, ?string $id, string $result='SUCCESS'): void {
        $pdo->prepare('INSERT INTO audit_events(actor_user_id,action,object_type,object_id,result) VALUES(?,?,?,?,?)')->execute([$actor,$action,$type,$id,$result]);
    }
}
