<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        return self::apply($request, $next($request));
    }

    public static function apply(Request $request, Response $response): Response
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Do not restrict payment, camera or geolocation until compatibility is verified.
            'Permissions-Policy' => 'microphone=(), usb=(), magnetometer=()',
        ];

        if (config('security_headers.csp_report_only') === true) {
            // Candidate policy, not enforced. Inline scripts and eval intentionally
            // remain disallowed in the candidate so legacy usage can be identified.
            $headers['Content-Security-Policy-Report-Only'] = implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'self'",
                "script-src 'self' https://cdn.jsdelivr.net https://app.midtrans.com https://app.sandbox.midtrans.com",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self' https://app.midtrans.com https://app.sandbox.midtrans.com",
                "frame-src 'self' https://app.midtrans.com https://app.sandbox.midtrans.com",
                "form-action 'self'",
            ]);
        }

        // Opt in only after HTTPS and trusted proxy configuration are verified.
        if (config('security_headers.hsts_enabled') === true
            && app()->environment('production') && $request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=86400';
        }

        foreach ($headers as $name => $value) {
            if (!$response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
