<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agrega las cabeceras de seguridad a toda respuesta. Nunca pisa una cabecera que
 * la respuesta ya trae (por ejemplo, las de las fotos privadas).
 */
class SecurityHeaders
{
    /** @var array<string, string> */
    private const array BASE_HEADERS = [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
    ];

    /**
     * Livewire, Flux y Alpine necesitan scripts y estilos en línea; por eso la política
     * arranca en modo report-only y se revisan las violaciones antes de bloquear.
     *
     * @var list<string>
     */
    private const array CSP_DIRECTIVES = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
        "style-src 'self' 'unsafe-inline'",
        "img-src 'self' data: blob:",
        "font-src 'self' data:",
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! (bool) config('security.headers.enabled', true)) {
            return $response;
        }

        foreach (self::BASE_HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        $this->applyContentSecurityPolicy($response);
        $this->applyStrictTransportSecurity($request, $response);

        return $response;
    }

    private function applyContentSecurityPolicy(Response $response): void
    {
        $mode = config('security.headers.csp_mode', 'report-only');

        if ($mode !== 'report-only' && $mode !== 'enforce') {
            return;
        }

        $directives = self::CSP_DIRECTIVES;

        if ($mode === 'enforce') {
            $directives[] = "frame-ancestors 'none'";
        }

        $reportUri = config('security.headers.csp_report_uri');

        if (is_string($reportUri) && $reportUri !== '') {
            $directives[] = 'report-uri '.$reportUri;
        }

        $header = $mode === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';

        if (! $response->headers->has($header)) {
            $response->headers->set($header, implode('; ', $directives));
        }
    }

    private function applyStrictTransportSecurity(Request $request, Response $response): void
    {
        if (! (bool) config('security.headers.hsts.enabled', false) || ! $request->isSecure()) {
            return;
        }

        if ($response->headers->has('Strict-Transport-Security')) {
            return;
        }

        $value = 'max-age='.max(0, (int) config('security.headers.hsts.max_age', 31536000));

        if ((bool) config('security.headers.hsts.include_subdomains', true)) {
            $value .= '; includeSubDomains';
        }

        $response->headers->set('Strict-Transport-Security', $value);
    }
}
