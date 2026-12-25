<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class WalletAttendanceController extends Controller
{
    public function today(Request $request)
    {
        $request->validate([
            'child_id' => 'required|string|max:100',
        ]);

        $parent = $request->user();
        $childId = $request->input('child_id');
        $token = $request->bearerToken();

        $baseUrl = rtrim(
            (string) config('services.cbs_auth.url'),
            '/'
        );

        if (!$baseUrl) {
            return response()->json([
                'success' => false,
                'message' => 'CBS service is not configured.',
            ], 503);
        }

        // 1. Retrieve the parent's authorized CBS dependents.
        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->get(
                    $baseUrl . '/api/v1/users/me/dependents'
                );
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to connect to CBS.',
            ], 503);
        }

        if (in_array($response->status(), [401, 403])) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid CBS session.',
            ], 401);
        }

        if (!$response->successful() ||
            $response->json('success') !== true) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to retrieve dependents.',
            ], 503);
        }

        // 2. Find the selected child.
        $dependents = collect(
            $response->json('dependents', [])
        );

        $dependent = $dependents->first(
            function ($item) use ($childId) {
                return ($item['status'] ?? '') === 'ACTIVE'
                    && (
                        ($item['childId'] ?? null) === $childId
                        || ($item['dependentId'] ?? null) === $childId
                        || ($item['userCode'] ?? null) === $childId
                    );
            }
        );

        if (!$dependent) {
            return response()->json([
                'success' => false,
                'message' => 'Child not found or unauthorized.',
            ], 403);
        }

        // 3. Convert CBS user code to Skowla student ID.
        $userCode = $dependent['userCode'] ?? '';

        if (!preg_match(
            '/^SKOOLA-STUDENT-([1-9][0-9]*)$/D',
            $userCode,
            $matches
        )) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid student mapping.',
            ], 422);
        }

        $student = Student::where('id', $matches[1])
            ->whereNull('deleted_at')
            ->first();

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'Student not found.',
            ], 404);
        }

        // 4. Verify the actual Skowla guardian relationship.
        if (empty(trim((string) $parent->ic))) {
            return response()->json([
                'success' => false,
                'message' => 'Parent identity is unavailable.',
            ], 403);
        }

        $isGuardian = DB::table('guardians')
            ->where('student_id', $student->id)
            ->where('ic', $parent->ic)
            ->whereNotNull('ic')
            ->where('ic', '<>', '')
            ->exists();

        if (!$isGuardian) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized student access.',
            ], 403);
        }

        // 5. Use Malaysia's current date.
        $timezone = 'Asia/Kuala_Lumpur';

        $today = Carbon::now($timezone);

        $startOfDay = $today->copy()
            ->startOfDay()
            ->format('Y-m-d H:i:s');

        $nextDay = $today->copy()
            ->addDay()
            ->startOfDay()
            ->format('Y-m-d H:i:s');

        // 6. Get the student's registered card IDs.
        $cardIds = collect([
            $student->card_id,
            $student->short_card_id,
        ])
            ->map(fn ($card) => strtoupper(trim((string) $card)))
            ->filter(fn ($card) => $card !== '')
            ->flatMap(fn ($card) => [
                substr($card, 0, 15),
                substr($card, 0, 10),
            ])
            ->unique()
            ->values()
            ->all();

        $firstRecord = null;
        $latestRecord = null;
        $absentRecord = null;
        $attendanceStatus = null;

        if (!empty($cardIds)) {

            // Retrieve today's records for this student.
            $baseQuery = DB::table('records')
                ->whereIn(
                    DB::raw('UPPER(TRIM(card_id))'),
                    $cardIds
                )
                ->where('time', '>=', $startOfDay)
                ->where('time', '<', $nextDay);

            // Retrieve actual card and PIN scans.
            $scanQuery = (clone $baseQuery)
                ->whereIn('type', ['card', 'pin'])
                ->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereRaw(
                            "LOWER(TRIM(status)) IN (?, ?, ?)",
                            ['', 'attend', 'late']
                        );
                });

            // First check-in of the day.
            $firstRecord = (clone $scanQuery)
                ->orderBy('time', 'asc')
                ->orderBy('id', 'asc')
                ->first();

            // Most recent scan of the day.
            $latestRecord = (clone $scanQuery)
                ->orderBy('time', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($firstRecord) {

                // Use the first classified arrival status.
                $classifiedRecord = (clone $scanQuery)
                    ->whereRaw(
                        "LOWER(TRIM(status)) IN (?, ?)",
                        ['attend', 'late']
                    )
                    ->orderBy('time', 'asc')
                    ->orderBy('id', 'asc')
                    ->first();

                if ($classifiedRecord) {
                    $attendanceStatus = strtolower(
                        trim($classifiedRecord->status)
                    );
                }

            } else {

                // Only mark absent when an actual absent
                // record exists and there is no valid scan.
                $absentRecord = (clone $baseQuery)
                    ->whereRaw(
                        "LOWER(TRIM(status)) = ?",
                        ['absent']
                    )
                    ->orderBy('time', 'desc')
                    ->orderBy('id', 'desc')
                    ->first();

                if ($absentRecord) {
                    $attendanceStatus = 'absent';
                }
            }
        }

        // 8. Format the actual attendance timestamps.
        $checkInAt = $firstRecord
            ? Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $firstRecord->time,
                $timezone
            )
            : null;

        $lastSeenAt = $latestRecord
            ? Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $latestRecord->time,
                $timezone
            )
            : null;

        // 9. Return attendance information.
        return response()->json([
            'success' => true,

            'attendance' => [
                'student_id' => $student->id,
                'student_name' => $student->name,

                'date' => $today->format('Y-m-d'),

                'card_registered' => !empty($cardIds),

                'checked_in' => $firstRecord !== null,

                'status' => $attendanceStatus,

                'record_id' => $firstRecord->id
                    ?? $absentRecord->id
                    ?? null,

                'check_in_at' => $checkInAt
                    ? $checkInAt->toIso8601String()
                    : null,

                'check_in_time' => $checkInAt
                    ? $checkInAt->format('g:i A')
                    : null,

                'last_seen_at' => $lastSeenAt
                    ? $lastSeenAt->toIso8601String()
                    : null,

                'last_seen_time' => $lastSeenAt
                    ? $lastSeenAt->format('g:i A')
                    : null,

                'latest_record_id' => $latestRecord->id ?? null,

                'scan_type' => $latestRecord->type ?? null,
            ],

        ])->header('Cache-Control', 'no-store');
    }
}