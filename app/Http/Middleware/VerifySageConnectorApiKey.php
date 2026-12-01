<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class VerifySageConnectorApiKey
{
    public const HEARTBEAT = 'sage_connector_last_seen';

    /**
     * Handle an incoming request from SageConnector.
     * 
     * Validates the X-Api-Key header against the configured secret.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-Api-Key');
        $expectedKey = config('services.sage_connector.api_key');

        if (empty($expectedKey)) {
            Log::error('SageConnector: API key not configured in services.sage_connector.api_key');
            return response()->json([
                'error' => 'Server configuration error'
            ], 500);
        }

        if (empty($apiKey)) {
            Log::warning('SageConnector: Request without X-Api-Key header', [
                'ip' => $request->ip(),
                'url' => $request->fullUrl(),
            ]);
            
            return response()->json([
                'error' => 'Missing X-Api-Key header'
            ], 401);
        }

        if (!hash_equals($expectedKey, $apiKey)) {
            Log::warning('SageConnector: Invalid API key', [
                'ip' => $request->ip(),
                'url' => $request->fullUrl(),
                'provided_key' => substr($apiKey, 0, 8) . '...',
            ]);
            
            return response()->json([
                'error' => 'Invalid API key'
            ], 401);
        }

        // API key is valid, proceed
        $this->recordContact($request);

        return $next($request);
    }

    /** Remember when the connector last called, so the Sage Sync page can say whether it is connected. */
    private function recordContact(Request $request): void
    {
        try {
            $seen = Cache::get(self::HEARTBEAT, ['codes' => null]);
            $seen['at'] = now()->toIso8601String();
            // The regular poll says whether the connector is limited to test customers (the /check probe asks for 1 only)
            if ($request->is('api/connector/customers/pending') && (int) $request->input('limit') > 1) {
                $seen['codes'] = trim((string) $request->input('codes', '')) ?: null;
                // An older connector sends no status report
                if (! $request->hasHeader('X-Connector-Status')) {
                    unset($seen['report']);
                }
            }
            $report = json_decode((string) base64_decode((string) $request->header('X-Connector-Status'), true), true);
            if (is_array($report)) {
                $seen['report'] = [
                    'sageProblem' => isset($report['sageProblem']) ? mb_substr((string) $report['sageProblem'], 0, 200) : null,
                    'itemCode' => (bool) ($report['itemCode'] ?? false),
                    'lookbackDays' => (int) ($report['lookbackDays'] ?? 0),
                ];
            }
            Cache::forever(self::HEARTBEAT, $seen);
        } catch (\Throwable $e) {
            Log::warning('SageConnector: could not record contact', ['error' => $e->getMessage()]);
        }
    }
}
