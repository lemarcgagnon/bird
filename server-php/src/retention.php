<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

const RETENTION_SESSION_IDLE_DAYS = 1;
const RETENTION_AUTHORIZATION_GRACE_DAYS = 7;
const RETENTION_RATE_LIMIT_DAYS = 2;
const RETENTION_APP_LOG_DAYS = 90;
const RETENTION_AUDIT_LOG_DAYS = 730;
const RETENTION_STRIPE_PAYLOAD_DAYS = 30;
const RETENTION_NOTIFICATION_DAYS = 90;

function retention_execute(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

function retention_cleanup(PDO $pdo): array
{
    $now = sql_utc_datetime();
    $sessionIdle = sql_utc_datetime('-' . RETENTION_SESSION_IDLE_DAYS . ' days');
    $authorizationCutoff = sql_utc_datetime('-' . RETENTION_AUTHORIZATION_GRACE_DAYS . ' days');
    $rateCutoff = sql_utc_datetime('-' . RETENTION_RATE_LIMIT_DAYS . ' days');
    $appLogCutoff = sql_utc_datetime('-' . RETENTION_APP_LOG_DAYS . ' days');
    $auditLogCutoff = sql_utc_datetime('-' . RETENTION_AUDIT_LOG_DAYS . ' days');
    $stripePayloadCutoff = sql_utc_datetime('-' . RETENTION_STRIPE_PAYLOAD_DAYS . ' days');
    $notificationCutoff = sql_utc_datetime('-' . RETENTION_NOTIFICATION_DAYS . ' days');

    return [
        'sessions_deleted' => retention_execute(
            $pdo,
            'DELETE FROM sessions WHERE expires_at < ? OR last_seen_at < ?',
            [$now, $sessionIdle]
        ),
        'verification_secrets_cleared' => retention_execute(
            $pdo,
            "UPDATE users
             SET pending_email = '', email_verification_code_hash = '',
                 email_verification_expires_at = NULL, email_verification_sent_at = NULL,
                 email_verification_attempts = 0, email_verification_blocked_until = NULL
             WHERE status <> 'pending' AND email_verification_expires_at IS NOT NULL
               AND email_verification_expires_at < ?",
            [$now]
        ),
        'export_authorizations_deleted' => retention_execute(
            $pdo,
            "DELETE FROM export_authorizations
             WHERE status IN ('authorized', 'processing', 'cancelled') AND expires_at < ?",
            [$authorizationCutoff]
        ),
        'library_authorizations_deleted' => retention_execute(
            $pdo,
            "DELETE FROM library_download_authorizations
             WHERE status IN ('authorized', 'processing', 'revoked') AND expires_at < ?",
            [$authorizationCutoff]
        ),
        'rate_limits_deleted' => retention_execute($pdo, 'DELETE FROM auth_rate_limits WHERE reset_at < ?', [$rateCutoff]),
        'app_logs_deleted' => retention_execute($pdo, 'DELETE FROM app_logs WHERE created_at < ?', [$appLogCutoff]),
        'audit_logs_deleted' => retention_execute($pdo, 'DELETE FROM audit_logs WHERE created_at < ?', [$auditLogCutoff]),
        'stripe_payloads_cleared' => retention_execute(
            $pdo,
            "UPDATE stripe_events SET payload = '' WHERE created_at < ? AND payload <> ''",
            [$stripePayloadCutoff]
        ),
        'ticket_notifications_deleted' => retention_execute(
            $pdo,
            "DELETE FROM ticket_notifications
             WHERE created_at < ? AND status IN ('sent', 'skipped', 'failed')",
            [$notificationCutoff]
        ),
    ];
}
