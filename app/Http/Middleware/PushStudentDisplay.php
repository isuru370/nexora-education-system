<?php

namespace App\Http\Middleware;

use App\Support\StudentDisplay;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * After a successful scan / attendance / payment request, put the student
 * on the user's Student Display (App\Support\StudentDisplay).
 *
 * ->middleware('display.push:payment')
 *
 * The student is found from the request's code (code, qr_code or the first
 * payment's code). The request itself is never changed or slowed down by a
 * display problem.
 */
class PushStudentDisplay
{
    public function handle(Request $request, Closure $next, string $event = StudentDisplay::SCAN)
    {
        $response = $next($request);

        try {
            $user = $request->user();
            $status = $response->getStatusCode();

            if (!$user || $status < 200 || $status >= 300) {
                return $response;
            }

            $message = null;
            if ($response instanceof JsonResponse) {
                $body = $response->getData(true);
                if (!is_array($body) || ($body['success'] ?? null) === false || ($body['status'] ?? null) === 'error') {
                    return $response;
                }
                $message = is_string($body['message'] ?? null) ? $body['message'] : null;
            }

            $code = $request->input('code') ?? $request->input('qr_code') ?? $request->input('payments.0.code');
            $studentId = StudentDisplay::studentIdFor(is_string($code) ? $code : null);

            if ($studentId) {
                StudentDisplay::push((int) $user->id, $studentId, $event, $message);
            }
        } catch (Throwable $e) {
            Log::warning('Student display push failed', ['error' => $e->getMessage()]);
        }

        return $response;
    }
}
