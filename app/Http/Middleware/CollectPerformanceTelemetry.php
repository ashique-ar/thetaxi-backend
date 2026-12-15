<?php

namespace App\Http\Middleware;

use App\Services\PerformanceTelemetry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CollectPerformanceTelemetry
{
    public function __construct(private PerformanceTelemetry $telemetry)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->telemetry->start();
        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $this->telemetry->responseReady();
            throw $exception;
        }
        $this->telemetry->responseReady();

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $this->telemetry->finish($request, $response);
        } catch (\Throwable $exception) {
            Log::warning('Performance telemetry could not be persisted', ['message' => $exception->getMessage()]);
        }
    }
}
