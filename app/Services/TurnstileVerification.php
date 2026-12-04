<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileVerification
{
    public function accepts(Request $request, string $action): bool
    {
        if (!config('services.turnstile.enabled')) return true;

        $secret = (string) config('services.turnstile.secret_key');
        $token = (string) $request->input('cf-turnstile-response');
        if ($secret === '' || (string) config('services.turnstile.site_key') === '' || $token === '') return false;

        try {
            $response = Http::asForm()->connectTimeout(2)->timeout(5)->post(
                (string) config('services.turnstile.verify_url'),
                ['secret' => $secret, 'response' => $token, 'remoteip' => $request->ip()]
            );
            $result = $response->json();

            return $response->successful() && ($result['success'] ?? false) === true
                && ($result['action'] ?? null) === $action;
        } catch (\Throwable $exception) {
            Log::warning('Turnstile verification failed closed', ['error' => $exception->getMessage()]);
            return false;
        }
    }
}
