<?php
declare(strict_types=1);

class Log
{
    public static function add(?int $userId, string $action, ?string $entity = null, ?int $entityId = null, ?string $details = null): void
    {
        try {
            Database::run('INSERT INTO activity_logs (user_id, action, entity, entity_id, details, ip_address) VALUES (?,?,?,?,?,?)',
                [$userId, $action, $entity, $entityId, $details !== null ? mb_substr($details, 0, 500) : null, client_ip()]);
        } catch (Throwable $e) {
            // logging must never break the main workflow
        }
    }
}
