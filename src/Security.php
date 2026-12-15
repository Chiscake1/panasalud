<?php
declare(strict_types=1);

namespace Panasalud;

use PDO;

final class Security
{
    public static function normalizedIdentifier(string $identifier): string
    {
        return strtolower(trim($identifier));
    }

    public static function identifierDigest(string $identifier): string
    {
        return hash_hmac('sha256', self::normalizedIdentifier($identifier), \app_key());
    }

    public static function ipDigest(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $ip = 'unknown';
        }
        return substr(hash_hmac('sha256', $ip, \app_key()), 0, 40);
    }

    public static function isThrottled(PDO $pdo, string $identifierDigest, string $ipDigest, ?int $userId = null): bool
    {
        $cutoff=0;
        if ($userId !== null) {
            $q=$pdo->prepare("SELECT detail FROM audit_events WHERE action='ACCOUNT_UNLOCK'
                AND object_type='usuarios' AND object_id=? AND result='SUCCESS' ORDER BY id DESC LIMIT 1");
            $q->execute([(string)$userId]);
            $data=json_decode((string)($q->fetchColumn() ?: '{}'),true);
            $value=is_array($data)?($data['attempt_cutoff']??null):null;
            if (is_string($value) && preg_match('/^[0-9]+$/D',$value) && strlen($value)<=18) $cutoff=(int)$value;
        }
        $statement = $pdo->prepare(
            'SELECT
                SUM(identifier_entered = :identifier AND id > :cutoff) AS identifier_failures,
                SUM(ip = :ip) AS ip_failures
             FROM login_attempts
             WHERE success = 0 AND occurred_at >= (NOW() - INTERVAL 15 MINUTE)
               AND (identifier_entered = :identifier_again OR ip = :ip_again)'
        );
        $statement->execute([
            'identifier' => $identifierDigest,
            'cutoff' => $cutoff,
            'ip' => $ipDigest,
            'identifier_again' => $identifierDigest,
            'ip_again' => $ipDigest,
        ]);
        $counts = $statement->fetch() ?: [];
        return (int) ($counts['identifier_failures'] ?? 0) >= 5
            || (int) ($counts['ip_failures'] ?? 0) >= 25;
    }

    public static function registrationMarker(): string
    {
        // Seguridad: el "\0" inicial nunca sobrevive al trim de un identificador de login,
        // así los fallos de registro no se confunden con los de una cuenta.
        return hash_hmac('sha256', "\0registro", \app_key());
    }

    public static function isRegistrationBlocked(PDO $pdo, string $ipDigest): bool
    {
        // 5 registros fallidos desde la IP en 2 horas la bloquean 2 horas desde el último fallo.
        $statement = $pdo->prepare(
            'SELECT COUNT(*) = 5
                    AND MAX(occurred_at) > (NOW() - INTERVAL 2 HOUR)
                    AND MIN(occurred_at) >= (MAX(occurred_at) - INTERVAL 2 HOUR)
             FROM (SELECT occurred_at FROM login_attempts
                   WHERE identifier_entered = :marker AND ip = :ip AND success = 0
                   ORDER BY occurred_at DESC LIMIT 5) AS recent'
        );
        $statement->execute(['marker' => self::registrationMarker(), 'ip' => $ipDigest]);
        return (int) $statement->fetchColumn() === 1;
    }

    public static function recordLoginAttempt(PDO $pdo, string $identifierDigest, string $ipDigest, bool $success): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO login_attempts (identifier_entered, ip, success) VALUES (:identifier, :ip, :success)'
        );
        $statement->execute([
            'identifier' => $identifierDigest,
            'ip' => $ipDigest,
            'success' => $success ? 1 : 0,
        ]);
    }

    public static function passwordErrors(string $password): array
    {
        $length = preg_match_all('/./us', $password);
        $length = $length === false ? strlen($password) : $length;
        $errors = [];
        $maxBytes = defined('PASSWORD_ARGON2ID') ? 1024 : 72;
        if ($length < 12) {
            $errors[] = 'Usa al menos 12 caracteres.';
        }
        if (strlen($password) > $maxBytes) {
            $errors[] = "La contraseña es demasiado larga (máximo {$maxBytes} bytes).";
        }
        if (!preg_match('/\p{Lu}/u', $password)) {
            $errors[] = 'Incluye una letra mayúscula.';
        }
        if (!preg_match('/\p{Ll}/u', $password)) {
            $errors[] = 'Incluye una letra minúscula.';
        }
        if (!preg_match('/\p{N}/u', $password)) {
            $errors[] = 'Incluye un número.';
        }
        if (!preg_match('/[^\p{L}\p{N}]/u', $password)) {
            $errors[] = 'Incluye un carácter especial.';
        }
        return $errors;
    }

    // AUTH-04 · Hash de contraseña
    // Genera un hash adaptativo con Argon2id si está disponible y usa PASSWORD_DEFAULT como
    // alternativa. El algoritmo efectivo depende del PHP del entorno.
    public static function passwordHash(string $password): string
    {
        $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algorithm);
    }
}