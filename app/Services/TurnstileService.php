<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TurnstileService
{
    public function validate(Request $request, string $action): void
    {
        if ($request->filled('website') || $request->integer('form_started_at') > now()->subSeconds(2)->timestamp) {
            $this->reject($request, $action, 'honeypot_or_timing');
        }

        $secret = config('services.turnstile.secret');
        if (!$secret) {
            if (app()->isProduction() && config('security.turnstile.required_in_production')) {
                $this->reject($request, $action, 'missing_server_configuration');
            }
            return;
        }

        $token = (string) $request->input('cf-turnstile-response');
        if ($token === '' || strlen($token) > 4096) $this->reject($request, $action, 'missing_or_oversized_token');

        try {
            $result = Http::asForm()->timeout(5)->retry(1, 100)->post(
                'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                ['secret' => $secret, 'response' => $token, 'remoteip' => $request->ip()]
            )->throw()->json();
        } catch (\Throwable $exception) {
            report($exception);
            $this->reject($request, $action, 'verification_unavailable');
        }
        // El sitio responde con y sin "www.": ambos son el mismo dominio.
        $bareHost = fn ($host) => preg_replace('/^www\./i', '', strtolower((string) $host));
        $hostname = config('services.turnstile.hostname');
        // Vale el dominio desde el que se envió el formulario: un TURNSTILE_HOSTNAME mal escrito no debe bloquear a todos.
        $allowedHosts = array_map($bareHost, array_filter([$hostname, $request->getHost()]));
        // Motivo exacto en el log: sin él no se distingue un token vencido de un dominio mal configurado.
        $reason = match (true) {
            !($result['success'] ?? false) => 'invalid_challenge:'.implode(',', (array) ($result['error-codes'] ?? [])),
            ! in_array($bareHost($result['hostname'] ?? ''), $allowedHosts, true) => 'hostname_mismatch:'.($result['hostname'] ?? '').'!='.implode('|', $allowedHosts),
            ($result['action'] ?? null) !== $action => 'action_mismatch:'.($result['action'] ?? ''),
            default => null,
        };
        if ($reason) $this->reject($request, $action, $reason);
    }

    private function reject(Request $request, string $action, string $reason): never
    {
        Log::warning('security.turnstile_rejected', [
            'action' => str_replace(["\r", "\n"], '', $action),
            'reason' => mb_substr(str_replace(["\r", "\n"], '', $reason), 0, 200),
            'ip_hash' => hash('sha256', (string) $request->ip()),
        ]);

        throw ValidationException::withMessages(['form' => 'La verificación de seguridad venció o no es válida.']);
    }
}
