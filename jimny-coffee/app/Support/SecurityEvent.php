<?php

namespace App\Support;

use Monolog\Level;

/** Fixed event identifiers; never use request content as a log message. */
enum SecurityEvent: string
{
    case LoginSucceeded = 'auth.login_succeeded';
    case LoginFailed = 'auth.login_failed';
    case Logout = 'auth.logout';
    case LoginLockout = 'auth.lockout';
    case AccessDenied = 'access.denied';
    case CsrfRejected = 'request.csrf_rejected';
    case RateLimited = 'request.rate_limited';
    case WebhookIncomplete = 'payment.webhook_incomplete';
    case WebhookInvalidSignature = 'payment.webhook_invalid_signature';
    case WebhookConfigMissing = 'payment.webhook_config_missing';
    case WebhookRejected = 'payment.webhook_rejected';
    case WebhookFailed = 'payment.webhook_failed';
    case AiBusy = 'jsa.inference_busy';
    case AiGuardUnavailable = 'jsa.guard_unavailable';
    case AiGuardReleaseFailed = 'jsa.guard_release_failed';
    case AiResponseFailed = 'jsa.response_failed';
    case AiResponseTruncated = 'jsa.response_truncated';
    case AiDataUnavailable = 'jsa.data_unavailable';

    public function level(): Level
    {
        return match ($this) {
            self::LoginSucceeded, self::Logout => Level::Info,
            self::WebhookConfigMissing, self::WebhookFailed,
            self::AiGuardUnavailable, self::AiGuardReleaseFailed => Level::Error,
            default => Level::Warning,
        };
    }
}
