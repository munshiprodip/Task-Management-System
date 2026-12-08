<?php

namespace App\Http\Middleware;

use App\Services\SettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidMonitorToken
{
    public function __construct(
        private readonly SettingService $settings
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $all = $this->settings->all();

        if (empty($all['monitor_enabled'])) {
            abort(403, 'Monitoring display is currently disabled.');
        }

        $storedHash = (string) ($all['monitor_token_hash'] ?? '');
        $token = (string) $request->route('token');

        if ($storedHash === '' || $token === '' || ! hash_equals($storedHash, hash('sha256', $token))) {
            abort(403, 'Invalid or revoked monitoring display token.');
        }

        $allowedIpsRaw = trim((string) ($all['monitor_allowed_ips'] ?? ''));
        if ($allowedIpsRaw !== '') {
            $allowed = array_values(array_filter(array_map(
                'trim',
                preg_split('/[\s,;]+/', $allowedIpsRaw) ?: []
            )));

            if (count($allowed) > 0 && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
                abort(403, 'Monitoring display access is restricted to the authorized internal network.');
            }
        }

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
