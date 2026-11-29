<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Request-local nonce: generated before any Blade view is rendered.
        // Never persist it in the session or share it across requests.
        $request->attributes->set('jimny.csp_nonce', base64_encode(random_bytes(32)));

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

        $enforce = config('security_headers.csp_enforce', false) === true;
        if ($enforce || config('security_headers.csp_report_only') === true) {
            // Enforcement is explicit; the existing report-only default is unchanged.
            // Only explicitly marked script blocks receive a nonce.
            // Inline event handlers and dynamic evaluation remain disallowed.
            $nonce = $request->attributes->get('jimny.csp_nonce');
            $scriptNonce = is_string($nonce) && preg_match('/\\A[A-Za-z0-9+\\/]{43}=\\z/', $nonce)
                ? " 'nonce-{$nonce}'"
                : '';
            $header = $enforce ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
            $headers[$header] = implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'self'",
                "script-src 'self' https://app.midtrans.com https://app.sandbox.midtrans.com".$scriptNonce,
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
