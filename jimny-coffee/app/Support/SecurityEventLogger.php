<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use Throwable;

/** Dedicated local sink: no Laravel shared context, arbitrary messages or exception payloads. */
final class SecurityEventLogger
{
    public function __construct(
        private readonly string $path,
        private readonly int $retentionDays,
        private readonly string $fingerprintKey,
    ) {}

    public static function record(
        SecurityEvent $event,
        ?Request $request = null,
        ?int $actorId = null,
        ?string $actorRole = null,
    ): bool {
        try {
            $logger = new self(
                (string) config('security_events.path'),
                (int) config('security_events.days', 30),
                (string) config('app.key', ''),
            );

            return $logger->write($event, $request, $actorId, $actorRole);
        } catch (Throwable) {
            return self::writeFailed();
        }
    }

    /** Resolve only the server-authenticated actor; failure must not change the response. */
    public static function recordAuthenticated(SecurityEvent $event, Request $request): bool
    {
        try {
            $user = $request->user();
            $id = $user?->getAuthIdentifier();
            $role = $user?->role;

            return self::record($event, $request,
                is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : null,
                is_string($role) ? $role : null);
        } catch (Throwable) {
            return self::record($event, $request);
        }
    }

    public function write(
        SecurityEvent $event,
        ?Request $request = null,
        ?int $actorId = null,
        ?string $actorRole = null,
    ): bool {
        try {
            $context = ['schema_version' => 1];

            // The caller supplies server-authenticated identity, never a request body field.
            if ($actorId !== null && $actorId > 0) {
                $context['actor_id'] = $actorId;
                if (in_array($actorRole, ['admin', 'owner', 'kasir'], true)) {
                    $context['actor_role'] = $actorRole;
                }
            }

            if ($request !== null) {
                $method = $request->getMethod();
                if (in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], true)) {
                    $context['method'] = $method;
                }
                $route = $request->route();
                $name = $route instanceof Route ? $route->getName() : null;
                if (is_string($name) && preg_match('/\A[A-Za-z0-9_.-]{1,120}\z/D', $name)) {
                    $context['route'] = $name;
                }
                $ip = $request->ip();
                if ($this->fingerprintKey !== '' && is_string($ip)
                    && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                    $packed = inet_pton($ip);
                    if ($packed !== false) {
                        $context['ip_hash'] = hash_hmac('sha256', 'jimny-security-ip:v1:'.$packed, $this->fingerprintKey);
                    }
                }
            }

            if ($this->path === '') {
                return self::writeFailed();
            }

            $handler = new RotatingFileHandler(
                $this->path, max(1, min(90, $this->retentionDays)), Level::Info, true, 0600, true,
            );
            $handler->setFormatter(new JsonFormatter());
            $logger = new Logger('security');
            $logger->pushHandler($handler);
            try {
                $logger->log($event->level(), $event->value, $context);
            } finally {
                $handler->close();
            }

            return true;
        } catch (Throwable) {
            return self::writeFailed();
        }
    }

    private static function writeFailed(): bool
    {
        // Never re-report the original throwable: it may contain sensitive data.
        try {
            @error_log('JIMNY security event log write failed.');
        } catch (Throwable) {
            // Logging failures must not change the caller's security decision.
        }

        return false;
    }
}
