<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCbsParent
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication token is required.',
            ], 401);
        }

        $baseUrl = config('services.cbs_auth.url');
        $organizationId = config('services.cbs_auth.organization_id');

        if (!$baseUrl || !$organizationId) {
            return response()->json([
                'success' => false,
                'message' => 'CBS authentication is not configured.',
            ], 503);
        }

        // Verify the access token with CBS.
        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->get(
                    rtrim($baseUrl, '/') .
                    '/api/v1/users/me/profile'
                );

        } catch (\Throwable $e) {
            Log::warning('CBS parent authentication connection failed.');

            return response()->json([
                'success' => false,
                'message' => 'Unable to connect to CBS.',
            ], 503);
        }

        if (in_array($response->status(), [401, 403, 404], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired CBS session.',
            ], 401);
        }

        if (!$response->successful()) {
            return response()->json([
                'success' => false,
                'message' => 'CBS authentication is unavailable.',
            ], 503);
        }

        $data = $response->json();

        if (
            !is_array($data) ||
            ($data['success'] ?? false) !== true ||
            !is_array($data['user'] ?? null)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid CBS profile.',
            ], 401);
        }

        $cbsUser = $data['user'];

        // Verify the CBS organization.
        if (($cbsUser['organizationId'] ?? null) !== $organizationId) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid organization.',
            ], 403);
        }

        // Only active CBS users are allowed.
        if (($cbsUser['status'] ?? null) !== 'ACTIVE') {
            return response()->json([
                'success' => false,
                'message' => 'CBS account is not active.',
            ], 403);
        }

        // Extract the Laravel parent ID from the CBS user code.
        $userCode = $cbsUser['userCode'] ?? '';

        if (
            !is_string($userCode) ||
            !preg_match(
                '/^SKOOLA-PARENT-([1-9][0-9]*)$/D',
                $userCode,
                $matches
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid Skowla parent account.',
            ], 403);
        }

        $parentId = $matches[1];

        // Find the corresponding Laravel parent.
        $user = User::find($parentId);

        if (!$user || !$user->hasRole('parent')) {
            return response()->json([
                'success' => false,
                'message' => 'Skowla parent account not found.',
            ], 403);
        }

        // Verify the email matches the Laravel parent.
        $cbsEmail = $cbsUser['email'] ?? null;

        if (
            !is_string($cbsEmail) ||
            empty(trim($cbsEmail)) ||
            empty($user->email) ||
            strcasecmp(trim($cbsEmail), trim($user->email)) !== 0
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Parent account identity does not match.',
            ], 403);
        }

        // Make the verified parent available to the controller.
        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        return $next($request);
    }
}