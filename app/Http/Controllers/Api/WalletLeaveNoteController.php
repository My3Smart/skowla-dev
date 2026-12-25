<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentLeaveNote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class WalletLeaveNoteController extends Controller
{
    /**
     * Verify that the selected child belongs to
     * the authenticated parent.
     */
    private function resolveStudent(Request $request, string $childId)
    {
        $parent = $request->user();

        $baseUrl = rtrim(
            (string) config('services.cbs_auth.url'),
            '/'
        );

        abort_if(
            !$baseUrl,
            503,
            'CBS service is not configured.'
        );

        try {
            $response = Http::withToken($request->bearerToken())
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->get(
                    $baseUrl . '/api/v1/users/me/dependents'
                );
        } catch (\Throwable $e) {
            abort(503, 'Unable to connect to CBS.');
        }

        abort_if(
            in_array($response->status(), [401, 403]),
            401,
            'Invalid CBS session.'
        );

        abort_if(
            !$response->successful()
            || $response->json('success') !== true,
            503,
            'Unable to retrieve dependents.'
        );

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

        abort_if(
            !$dependent,
            403,
            'Child not found or unauthorized.'
        );

        $userCode = $dependent['userCode'] ?? '';

        abort_if(
            !preg_match(
                '/^SKOOLA-STUDENT-([1-9][0-9]*)$/D',
                $userCode,
                $matches
            ),
            422,
            'Invalid student mapping.'
        );

        $student = Student::where('id', $matches[1])
            ->whereNull('deleted_at')
            ->first();

        abort_if(
            !$student,
            404,
            'Student not found.'
        );

        abort_if(
            empty(trim((string) $parent->ic)),
            403,
            'Parent identity is unavailable.'
        );

        $isGuardian = DB::table('guardians')
            ->where('student_id', $student->id)
            ->where('ic', $parent->ic)
            ->whereNotNull('ic')
            ->where('ic', '<>', '')
            ->exists();

        abort_if(
            !$isGuardian,
            403,
            'Unauthorized student access.'
        );

        return $student;
    }

    /**
     * Retrieve leave notes submitted by the parent
     * for the selected child.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'child_id' => 'required|string|max:100',
        ]);

        $student = $this->resolveStudent(
            $request,
            $validated['child_id']
        );

        // Get today's date in Malaysian timezone.
        $today = Carbon::now('Asia/Kuala_Lumpur')->toDateString();

        $notes = StudentLeaveNote::where(
            'student_id',
            $student->id
        )
            ->where('user_id', $request->user()->id)

            // Only display leave notes within the valid date range.
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)

            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'success' => true,
            'leave_notes' => $notes,
        ])->header('Cache-Control', 'no-store');
    }

    private function syncAttendanceRemarks(
        Student $student,
        StudentLeaveNote $note
    ): int {
        // Get the student's registered card numbers.
        $cardIds = collect([
            $student->card_id,
            $student->short_card_id,
        ])
            ->map(fn($card) => strtoupper(trim((string) $card)))
            ->filter(fn($card) => $card !== '')
            ->flatMap(fn($card) => [
                substr($card, 0, 15),
                substr($card, 0, 10),
            ])
            ->unique()
            ->values()
            ->all();

        if (empty($cardIds)) {
            return 0;
        }

        // Exclude card aliases that may belong to another student.
        $otherCardIds = Student::where('id', '<>', $student->id)
            ->whereNull('deleted_at')
            ->get(['card_id', 'short_card_id'])
            ->flatMap(fn($other) => [
                $other->card_id,
                $other->short_card_id,
            ])
            ->map(fn($card) => strtoupper(trim((string) $card)))
            ->filter(fn($card) => $card !== '')
            ->flatMap(fn($card) => [
                substr($card, 0, 15),
                substr($card, 0, 10),
            ])
            ->unique()
            ->all();

        $cardIds = array_values(
            array_diff($cardIds, $otherCardIds)
        );

        if (empty($cardIds)) {
            return 0;
        }

        // Match the full leave date range.
        $startDate = Carbon::parse(
            $note->start_date,
            'Asia/Kuala_Lumpur'
        )->startOfDay()->format('Y-m-d H:i:s');

        $endDate = Carbon::parse(
            $note->end_date,
            'Asia/Kuala_Lumpur'
        )->addDay()->startOfDay()->format('Y-m-d H:i:s');

        // Combine leave type and reason.
        $remarks = $note->type . ' - ' . $note->reason;

        // Update matching late and absent records only.
        return DB::table('records')
            ->whereIn(
                DB::raw('UPPER(TRIM(card_id))'),
                $cardIds
            )
            ->where('time', '>=', $startDate)
            ->where('time', '<', $endDate)
            ->whereRaw(
                'LOWER(TRIM(status)) IN (?, ?)',
                ['late', 'absent']
            )
            ->update([
                'remarks' => $remarks,
                'leave_note_id' => $note->id,
            ]);
    }

    /**
     * Submit a new sick or leave note.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'child_id' => 'required|string|max:100',

            'type' => 'required|in:Sakit,Cuti',

            'start_date' => 'required|date_format:Y-m-d',

            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],

            'reason' => 'required|string|max:2000',

            'mc_text' => 'nullable|string|max:10000',

            // Do not accept image attachments.
            'image' => 'prohibited',
            'images' => 'prohibited',
            'photo' => 'prohibited',
            'mc_image' => 'prohibited',
        ]);

        $student = $this->resolveStudent(
            $request,
            $validated['child_id']
        );

        abort_if(
            !$student->school_id,
            422,
            'Student is not assigned to a school.'
        );

        $mcText = $validated['type'] === 'Sakit'
            ? trim($validated['mc_text'] ?? '')
            : null;

        // Reject image data URLs instead of OCR text.
        if (
            $mcText && preg_match(
                '/data\s*:\s*image\//i',
                $mcText
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Only extracted MC text is allowed.',
            ], 422);
        }

        $result = DB::transaction(function () use ($student, $request, $validated, $mcText) {
            // Lock the student during submission.
            Student::where('id', $student->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Save the leave note.
            $note = StudentLeaveNote::create([
                'student_id' => $student->id,

                'user_id' => $request->user()->id,

                'school_id' => $student->school_id,

                'type' => $validated['type'],

                'start_date' => $validated['start_date'],

                'end_date' => $validated['end_date'],

                'reason' => trim($validated['reason']),

                'mc_text' => $mcText ?: null,

                // Automatically accepted.
                // No teacher approval required.
                'status' => 'approved',

                'reviewed_by' => null,

                'reviewed_at' => null,
            ]);

            // Synchronize attendance remarks.
            $updatedRecords = $this->syncAttendanceRemarks(
                $student,
                $note
            );

            return [
                'note' => $note,
                'updated_records' => $updatedRecords,
            ];
        });

        return response()->json([
            'success' => true,

            'message' => 'Leave note submitted successfully.',

            'leave_note' => $result['note'],

            'updated_records' => $result['updated_records'],

        ], 201)->header('Cache-Control', 'no-store');
    }
}