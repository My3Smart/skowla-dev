<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Services\OdooService;
use App\Models\Canteen;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CanteenController extends Controller
{
    public function menu(Request $request)
    {
        $request->validate([
            'child_id' => 'required|string|max:100',
        ]);

        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required.',
            ], 401);
        }

        try {
            // 1. Verify the parent's dependents through CBS.
            $cbsUrl = rtrim(
                (string) config('services.cbs_auth.url'),
                '/'
            );

            if (!$cbsUrl) {
                throw new \RuntimeException(
                    'CBS authentication URL is missing.'
                );
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->get($cbsUrl . '/api/v1/users/me/dependents');

            if (in_array($response->status(), [401, 403])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid or expired session.',
                ], 401);
            }

            $response->throw();

            $dependents = $response->json('dependents');

            if (!is_array($dependents)) {
                throw new \RuntimeException(
                    'Invalid CBS dependents response.'
                );
            }

            // 2. Find the selected child.
            $dependent = collect($dependents)->first(
                function ($item) use ($request) {
                    $id = $item['childId']
                        ?? $item['dependentId']
                        ?? $item['userCode']
                        ?? '';

                    return (string) $id ===
                        (string) $request->child_id
                        && ($item['status'] ?? '') === 'ACTIVE';
                }
            );

            if (!$dependent) {
                return response()->json([
                    'success' => false,
                    'message' => 'Child is not linked to this parent.',
                ], 403);
            }

            // 3. Extract the Skowla student ID.
            $userCode = $dependent['userCode'] ?? '';

            if (!preg_match(
                '/^SKOOLA-STUDENT-([1-9][0-9]*)$/',
                $userCode,
                $matches
            )) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid Skowla student code.',
                ], 422);
            }

            $studentId = (int) $matches[1];

            $student = Student::find($studentId);

            if (!$student) {
                return response()->json([
                    'success' => false,
                    'message' => 'Student not found in Skowla.',
                ], 404);
            }

            // 4. Find the student's active canteen.
            $canteens = Canteen::where(
                    'school_id',
                    $student->school_id
                )
                ->where('is_active', true)
                ->where('preorder_enabled', true)
                ->get();

            if ($canteens->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No canteen is available for this school.',
                ], 404);
            }

            if ($canteens->count() > 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Multiple canteens found. Selection required.',
                ], 409);
            }

            $canteen = $canteens->first();

            if (!$canteen->odoo_warehouse_id ||
                !$canteen->odoo_pos_config_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Canteen configuration is incomplete.',
                ], 422);
            }

            // 5. Retrieve the real menu from Odoo.
            $odoo = app(OdooService::class);

            $menu = $odoo->getCanteenMenu(
                (int) $canteen->odoo_warehouse_id,
                (int) $canteen->odoo_pos_config_id
            );

            // 6. Return the menu to the wallet.
            return response()->json([
                'success' => true,

                'student' => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'school_id' => $student->school_id,
                ],

                'canteen' => [
                    'id' => $canteen->id,
                    'name' => $canteen->canteen_name,
                    'code' => $canteen->canteen_code,
                    'opening_time' => $canteen->opening_time,
                    'closing_time' => $canteen->closing_time,
                    'preorder_cutoff_time' =>
                        $canteen->preorder_cutoff_time,
                    'preorder_enabled' =>
                        $canteen->preorder_enabled,
                ],

                'products' => $menu['products'] ?? [],
            ]);

        } catch (\Throwable $e) {
            Log::error('Canteen menu retrieval failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to retrieve canteen menu.',
            ], 502);
        }
    }
}