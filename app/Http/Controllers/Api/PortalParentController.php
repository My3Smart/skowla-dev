<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\SchoolGrade;
use App\Models\Student;
use App\Models\SchoolSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Additive JSON endpoints for the React portal:
 * parent dashboard / profile / guardians / attendance,
 * school reports and class management.
 * Reuses the existing models + database; no Blade or schema changes.
 */
class PortalParentController extends Controller
{
    private function serializeAttendance(Attendance $a): array
    {
        return [
            'id' => $a->id,
            'date' => (string) $a->date,
            'check_in' => $a->check_in,
            'check_out' => $a->check_out,
            'status' => $a->status,
            'remarks' => $a->remarks ?? null,
            'student' => $a->student ? [
                'name' => $a->student->name,
                'grade' => $a->student->grade,
                'class_name' => $a->student->class_name,
                'school' => ['name' => $a->student->school?->name],
            ] : null,
        ];
    }

    /** Parent dashboard: children + today's attendance + yearly attend/absent counts. */
    public function dashboard(Request $request)
    {
        $parent = $request->user();

        $today = Carbon::now('Asia/Kuala_Lumpur');
        $todayDate = $today->format('Y-m-d');

        $yearStart = $today->copy()
            ->startOfYear()
            ->format('Y-m-d H:i:s');

        $yearEnd = $today->copy()
            ->addYear()
            ->startOfYear()
            ->format('Y-m-d H:i:s');

        // 1. Retrieve the parent's registered children.
        $studentIds = $parent->students
            ? $parent->students->pluck('id')->toArray()
            : [];

        $studentList = Student::whereIn('id', $studentIds)
            ->whereNull('deleted_at')
            ->with('school')
            ->get();

        $students = $studentList
            ->pluck('name', 'id')
            ->toArray();

        $attendanceList = collect();
        $attendanceData = [];

        // 2. Retrieve attendance for each student.
        foreach ($studentList as $student) {

            $attendanceData[$student->id] = [0, 0, 0];

            // Match registered full and short card numbers.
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
                continue;
            }

            // 3. Retrieve records for the current year.
            $records = DB::table('records')
                ->whereIn(
                    DB::raw('UPPER(TRIM(card_id))'),
                    $cardIds
                )
                ->where('time', '>=', $yearStart)
                ->where('time', '<', $yearEnd)
                ->where(function ($query) {
                    $query->where(function ($q) {
                        $q->whereIn('type', ['card', 'pin'])
                            ->where(function ($statusQuery) {
                                $statusQuery->whereNull('status')
                                    ->orWhereRaw(
                                        "LOWER(TRIM(status)) IN (?, ?, ?)",
                                        ['', 'attend', 'late']
                                    );
                            });
                    })->orWhereRaw(
                            "LOWER(TRIM(status)) = ?",
                            ['absent']
                        );
                })
                ->orderBy('time', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            // 4. Group records by attendance date.
            $dailyRecords = $records->groupBy(function ($record) {
                return substr($record->time, 0, 10);
            });

            foreach ($dailyRecords as $date => $dayRecords) {

                // Actual attendance scans.
                $scanRecords = $dayRecords->filter(function ($record) {
                    $status = strtolower(trim(
                        (string) $record->status
                    ));

                    return in_array($record->type, ['card', 'pin'])
                        && in_array($status, ['', 'attend', 'late']);
                });

                $firstScan = $scanRecords->first();

                // First scan containing a classified status.
                $classifiedRecord = $scanRecords->first(
                    function ($record) {
                        return in_array(
                            strtolower(trim((string) $record->status)),
                            ['attend', 'late']
                        );
                    }
                );

                $absentRecord = $dayRecords->last(
                    function ($record) {
                        return strtolower(trim(
                            (string) $record->status
                        )) === 'absent';
                    }
                );

                $status = 'unknown';
                $attendanceRecord = null;

                // Actual attendance takes priority over absence.
                if ($firstScan) {

                    $attendanceRecord = $classifiedRecord
                        ?? $firstScan;

                    if ($classifiedRecord) {
                        $status = strtolower(trim(
                            $classifiedRecord->status
                        ));
                    }

                } elseif ($absentRecord) {

                    $status = 'absent';
                    $attendanceRecord = $absentRecord;
                }

                if (!$attendanceRecord) {
                    continue;
                }

                // 5. Calculate yearly pie chart counts.
                // Only one attendance status per student per day.
                switch ($status) {
                    case 'attend':
                        $attendanceData[$student->id][0]++;
                        break;

                    case 'absent':
                        $attendanceData[$student->id][1]++;
                        break;

                    case 'late':
                        $attendanceData[$student->id][2]++;
                        break;
                }

                // 6. Today's attendance list.
                if ($date === $todayDate) {

                    $attendanceList->push([
                        'id' => $attendanceRecord->id,

                        'date' => $date,

                        'check_in' => $firstScan
                            ? substr($firstScan->time, 11, 8)
                            : null,

                        'check_out' => null,

                        'status' => $status,

                        'remarks' => $attendanceRecord->remarks ?? null,

                        'student' => [
                            'name' => $student->name,
                            'grade' => $student->grade,
                            'class_name' => $student->class_name,

                            'school' => [
                                'name' => $student->school?->name,
                            ],
                        ],
                    ]);
                }
            }
        }

        // 7. Return the existing React dashboard response.
        return response()->json([
            'parent' => [
                'id' => $parent->id,
                'name' => $parent->name,
                'ic' => $parent->ic,
                'address' => $parent->address,
            ],

            'students' => (object) $students,

            'attendanceList' => $attendanceList->values(),

            'attendanceData' => (object) $attendanceData,
        ]);
    }

    /** All attendance rows for the parent's children. */
    public function attendance(Request $request)
    {
        $parent = $request->user();

        $studentIds = $parent->students
            ? $parent->students->pluck('id')->toArray()
            : [];

        $students = Student::whereIn('id', $studentIds)
            ->whereNull('deleted_at')
            ->with('school')
            ->get();

        $attendanceList = collect();

        foreach ($students as $student) {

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
                continue;
            }

            // Exclude card numbers shared with another student.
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
                continue;
            }

            // Retrieve attendance from records.
            $records = DB::table('records')
                ->whereIn(
                    DB::raw('UPPER(TRIM(card_id))'),
                    $cardIds
                )
                ->whereNotNull('time')
                ->where(function ($query) {
                    $query->where(function ($q) {
                        $q->whereIn('type', ['card', 'pin'])
                            ->where(function ($statusQuery) {
                                $statusQuery->whereNull('status')
                                    ->orWhereRaw(
                                        "LOWER(TRIM(status)) IN (?, ?, ?)",
                                        ['', 'attend', 'late']
                                    );
                            });
                    })->orWhereRaw(
                            "LOWER(TRIM(status)) = ?",
                            ['absent']
                        );
                })
                ->orderBy('time', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            // Group multiple scans into one attendance row per day.
            $dailyRecords = $records->groupBy(function ($record) {
                return substr($record->time, 0, 10);
            });

            foreach ($dailyRecords as $date => $dayRecords) {

                $scanRecords = $dayRecords->filter(function ($record) {
                    $status = strtolower(trim(
                        (string) $record->status
                    ));

                    return in_array($record->type, ['card', 'pin'])
                        && in_array($status, ['', 'attend', 'late']);
                });

                $firstScan = $scanRecords->first();

                $classifiedRecord = $scanRecords->first(
                    function ($record) {
                        return in_array(
                            strtolower(trim((string) $record->status)),
                            ['attend', 'late']
                        );
                    }
                );

                $absentRecord = $dayRecords->last(
                    function ($record) {
                        return strtolower(trim(
                            (string) $record->status
                        )) === 'absent';
                    }
                );

                $status = 'unknown';
                $attendanceRecord = null;

                if ($firstScan) {

                    $attendanceRecord = $classifiedRecord
                        ?? $firstScan;

                    if ($classifiedRecord) {
                        $status = strtolower(trim(
                            $classifiedRecord->status
                        ));
                    }

                } elseif ($absentRecord) {

                    $status = 'absent';
                    $attendanceRecord = $absentRecord;
                }

                if (!$attendanceRecord) {
                    continue;
                }

                // Find the latest synchronized remarks
                // for the selected attendance status.
                $remarksRecord = $dayRecords->last(
                    function ($record) use ($status) {
                        return strtolower(trim(
                            (string) $record->status
                        )) === $status
                            && !empty(trim(
                                (string) $record->remarks
                            ));
                    }
                );

                $attendanceList->push([
                    'id' => $attendanceRecord->id,

                    'date' => $date,

                    'check_in' => $firstScan
                        ? substr($firstScan->time, 11, 8)
                        : null,

                    'check_out' => null,

                    'status' => $status,

                    'remarks' => $remarksRecord->remarks
                        ?? $attendanceRecord->remarks
                        ?? null,

                    'leave_note_id' => $remarksRecord->leave_note_id
                        ?? $attendanceRecord->leave_note_id
                        ?? null,

                    'student' => [
                        'id' => $student->id,
                        'name' => $student->name,
                        'grade' => $student->grade,
                        'class_name' => $student->class_name,
                        'school' => [
                            'name' => $student->school?->name,
                        ],
                    ],
                ]);
            }
        }

        return response()->json([
            'attendances' => $attendanceList
                ->sortByDesc('date')
                ->take(500)
                ->values(),
        ]);
    }

    private function serializeGuardian(User $g): array
    {
        return [
            'id' => $g->id,
            'name' => $g->name,
            'ic' => $g->ic,
            'phone_num' => $g->phone_num,
            'email' => $g->email,
            'username' => $g->username,
            'occupation' => $g->occupation,
            'relationship' => $g->relationship,
            'address' => $g->address,
        ];
    }

    /** Parent profile + additional guardians. */
    public function profile(Request $request)
    {
        $parent = $request->user();

        $guardians = collect($parent->additionalGuardians());

        $maxAdditionalGuardians = 3;
        $guardianCount = $guardians->count();

        $canAddGuardian = $guardianCount < $maxAdditionalGuardians;

        return response()->json([
            'parent' => [
                'id' => $parent->id,
                'name' => $parent->name,
                'email' => $parent->email,
                'ic' => $parent->ic,
                'phone_num' => $parent->phone_num,
                'occupation' => $parent->occupation,
                'relationship' => $parent->relationship,
                'username' => $parent->username,
                'address' => $parent->address,
                'guardian_limit' => $maxAdditionalGuardians,
                'guardian_count' => $guardianCount,
                'can_add_guardian' => $canAddGuardian,
            ],

            'state' => $parent->state
                ? ['name' => $parent->state->name]
                : null,

            'citie' => $parent->citie
                ? ['name' => $parent->citie->name]
                : null,

            'postcode' => $parent->postcode
                ? ['name' => $parent->postcode->name]
                : null,

            'guardians' => collect($guardians)
                ->map(fn($g) => [
                    'id' => $g->id,
                    'name' => $g->name,
                    'phone_num' => $g->phone ?? null,
                    'email' => $g->email ?? null,
                ])
                ->values(),
        ]);
    }

    /** Single guardian. */
    public function showGuardian(Request $request, $guardian)
    {
        // $guardian = guardians.id
        $guardianRecord = DB::table('guardians')
            ->where('id', $guardian)
            ->first();

        if (!$guardianRecord) {
            return response()->json([
                'message' => 'Guardian not found.'
            ], 404);
        }

        // Find full user details through email
        $user = User::where('email', $guardianRecord->email)->first();

        if (!$user) {
            return response()->json([
                'message' => 'Guardian user account not found.'
            ], 404);
        }

        // Get full user details
        $guardianData = $this->serializeGuardian($user);

        // IMPORTANT:
        // Override users.id with guardians.id
        $guardianData['id'] = $guardianRecord->id;

        return response()->json([
            'guardian' => $guardianData,
            'state' => $user->state?->name ?? '',
            'city' => $user->citie?->name ?? '',
            'postcode' => $user->postcode?->name ?? '',
        ]);
    }

    /** Detach + delete an additional guardian belonging to this parent's children. */
    public function destroyGuardian(Request $request, $guardian)
    {
        $parent = $request->user();

        // $guardian = guardians.id
        $guardianRecord = DB::table('guardians')
            ->where('id', $guardian)
            ->first();

        if (!$guardianRecord) {
            return response()->json([
                'message' => 'Guardian not found.'
            ], 404);
        }

        // Find guardian account from users table using email
        $user = User::where('email', $guardianRecord->email)->first();

        if (!$user) {
            return response()->json([
                'message' => 'Guardian user account not found.'
            ], 404);
        }

        // Prevent logged-in parent from deleting themselves
        if ($user->id === $parent->id) {
            return response()->json([
                'message' => 'You cannot delete your own account.'
            ], 422);
        }

        DB::beginTransaction();

        try {
            $guardianEmail = $guardianRecord->email;

            // 1. Delete guardian/student relationships
            DB::table('guardians')
                ->where('email', $guardianEmail)
                ->delete();

            // 2. Delete guardian account from users table
            $user->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Guardian deleted successfully.'
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            \Log::error('Guardian delete failed', [
                'guardian_id' => $guardian,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to delete guardian.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /* ---------------------------------------------------------------- */
    /* school                                                            */
    /* ---------------------------------------------------------------- */

    /** School reports (records table), same filters as the Blade page. */
    public function reports(Request $request)
    {
        $query = DB::table('records')
            ->leftJoin('students', 'records.card_id', '=', 'students.card_id')
            ->select(
                'records.card_id',
                'records.time',
                DB::raw('COALESCE(students.name, records.nama_pelajar) as student_name')
            );

        if ($request->filled('year')) {
            $query->whereYear('records.time', $request->year);
        }
        if ($request->filled('month')) {
            $query->whereMonth('records.time', $request->month);
        }
        if ($request->filled('date')) {
            $query->whereDate('records.time', $request->date);
        }

        return response()->json(
            $query->orderBy('records.time', 'desc')->limit(2000)->get()
        );
    }

    private function schoolId(Request $request): ?int
    {
        return $request->user()->school_id ? (int) $request->user()->school_id : null;
    }

    /** Class management: all grades + activated grades. */
    public function classManagement(Request $request)
    {
        $schoolId = $this->schoolId($request);

        $defaultGrades = [
            'Darjah 1',
            'Darjah 2',
            'Darjah 3',
            'Darjah 4',
            'Darjah 5',
            'Darjah 6',
            'Tingkatan 1',
            'Tingkatan 2',
            'Tingkatan 3',
            'Tingkatan 4',
            'Tingkatan 5',
            'Tingkatan 6',
        ];

        $grades = SchoolGrade::where('school_id', $schoolId)->get();

        $dbGrades = $grades->pluck('grade_name')->toArray();

        $activated = $grades
            ->where('is_active', true)
            ->pluck('grade_name')
            ->values()
            ->toArray();

        $sessions = SchoolSession::where('school_id', $schoolId)
            ->orderBy('start_time')
            ->get();

        $gradeSessions = $grades
            ->pluck('school_session_id', 'grade_name');

        return response()->json([
            'allGrades' => array_values(
                array_unique(array_merge($defaultGrades, $dbGrades))
            ),
            'activatedGrades' => $activated,
            'sessions' => $sessions,
            'gradeSessions' => (object) $gradeSessions->toArray(),
        ]);
    }

    public function activateGrade(Request $request)
    {
        $request->validate(['grade_name' => 'required|string|max:50']);

        $grade = SchoolGrade::firstOrCreate([
            'school_id' => $this->schoolId($request),
            'grade_name' => $request->grade_name,
        ]);
        $grade->is_active = 1;
        $grade->save();

        return response()->json(['success' => true]);
    }

    public function addGrade(Request $request)
    {
        $request->validate(['grade_name' => 'required|string|max:50']);

        SchoolGrade::firstOrCreate(
            ['school_id' => $this->schoolId($request), 'grade_name' => $request->grade_name],
            ['is_active' => true]
        );

        return response()->json(['success' => 'Grade added successfully!']);
    }

    public function deactivateGrade(Request $request)
    {
        $request->validate(['grade_name' => 'required|string|max:50']);

        $grade = SchoolGrade::where('school_id', $this->schoolId($request))
            ->where('grade_name', $request->grade_name)
            ->first();

        if ($grade) {
            $grade->is_active = false;
            $grade->save();
        }

        return response()->json(['success' => true]);
    }

    public function exportAttendance(Request $request)
    {
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\AttendancesExport($request->user()->id),
            'student_attendance.xlsx'
        );
    }

    public function saveSchoolSession(Request $request)
    {
        $data = $request->validate([
            'session_name' => ['required', 'in:morning,evening'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'is_active' => ['required', 'boolean'],
        ]);

        $schoolId = $this->schoolId($request);

        $session = SchoolSession::updateOrCreate(
            [
                'school_id' => $schoolId,
                'session_name' => $data['session_name'],
            ],
            [
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'is_active' => $data['is_active'],
            ]
        );

        return response()->json([
            'success' => 'School session saved successfully.',
            'session' => $session,
        ]);
    }

    public function assignGradeSession(Request $request)
    {
        $data = $request->validate([
            'grade_name' => ['required', 'string', 'max:255'],
            'school_session_id' => ['present', 'nullable', 'integer'],
        ]);

        $schoolId = $this->schoolId($request);

        $grade = SchoolGrade::where('school_id', $schoolId)
            ->where('grade_name', $data['grade_name'])
            ->where('is_active', true)
            ->firstOrFail();

        if ($data['school_session_id'] !== null) {
            $session = SchoolSession::where('school_id', $schoolId)
                ->where('id', $data['school_session_id'])
                ->where('is_active', true)
                ->first();

            if (!$session) {
                return response()->json([
                    'message' => 'Invalid or inactive school session.',
                ], 422);
            }
        }

        $grade->school_session_id = $data['school_session_id'];
        $grade->save();

        return response()->json([
            'success' => 'Grade session assigned successfully.',
            'grade' => $grade,
        ]);
    }
}
