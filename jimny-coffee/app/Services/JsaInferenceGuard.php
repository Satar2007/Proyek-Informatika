<?php

namespace App\Services;

use App\Support\SecurityEvent;
use App\Support\SecurityEventLogger;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/** A single application-wide lease for the shared local Ollama instance. */
final class JsaInferenceGuard
{
    public const KEY = 'jimny-jsa:ollama-inference:v1';
    public const LEASE_SECONDS = 180;
    public const RETRY_SECONDS = 5;
    public const MAX_RESPONSE_BYTES = 262144;
    public const STREAM_SECONDS = 55;

    public static function acquire(): ?Lock
    {
        $name = config('cache.default');
        $driver = config('cache.stores.'.$name.'.driver');
        $allowed = ['database', 'redis'];
        if (app()->environment('local', 'testing')) {
            $allowed[] = 'file';
        }
        if (app()->environment('testing')) {
            $allowed[] = 'array';
        }
        if (!in_array($driver, $allowed, true)) {
            throw new RuntimeException('Unsupported JSA inference lock store.');
        }
        $store = Cache::store($name)->getStore();
        if (!$store instanceof LockProvider) {
            throw new RuntimeException('JSA inference lock unavailable.');
        }
        $lock = $store->lock(self::KEY, self::LEASE_SECONDS);

        return $lock->get() ? $lock : null;
    }

    public static function release(Lock $lock): void
    {
        try {
            // Owner-aware release: never force-release another request's lease.
            $lock->release();
        } catch (Throwable $e) {
            SecurityEventLogger::record(SecurityEvent::AiGuardReleaseFailed); // The finite lease also permits recovery after worker failure.
        }
    }
}
