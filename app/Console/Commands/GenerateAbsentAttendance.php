<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateAbsentAttendance extends Command
{
    protected $signature = 'attendance:generate-absent';

    protected $description = 'Generate absent attendance records after school sessions end';

    public function handle(): int
    {
        $now = Carbon::now('Asia/Kuala_Lumpur');

        // Skip Saturday and Sunday.
        if ($now->isWeekend()) {
            $this->info('Weekend. Attendance processing skipped.');

            return self::SUCCESS;
        }

        $today = $now->format('Y-m-d');
        $currentTime = $now->format('H:i:s');

        $startOfDay = $now->copy()
            ->startOfDay()
            ->format('Y-m-d H:i:s');

        $nextDay = $now->copy()
            ->addDay()
            ->startOfDay()
            ->format('Y-m-d H:i:s');

        // Retrieve active students with active school sessions.
        $students = DB::table('students as s')
            ->join('school_grades as g', function ($join) {
                $join->on('g.school_id', '=', 's.school_id')
                    ->on('g.grade_name', '=', 's.grade');
            })
            ->join('school_sessions as ss', function ($join) {
                $join->on('ss.id', '=', 'g.school_session_id')
                    ->on('ss.school_id', '=', 's.school_id');
            })
            ->whereNull('s.deleted_at')
            ->whereRaw("LOWER(TRIM(s.status)) = ?", ['active'])
            ->where('g.is_active', 1)
            ->where('ss.is_active', 1)
            ->select(
                's.id',
                's.name',
                's.school_id',
                's.card_id',
                's.short_card_id',
                'ss.start_time',
                'ss.end_time'
            )
            ->get()
            ->groupBy('id');

        // Build card aliases to detect shared card numbers.
        $cardOwners = [];

        $registeredStudents = DB::table('students')
            ->whereNull('deleted_at')
            ->get(['id', 'card_id', 'short_card_id']);

        foreach ($registeredStudents as $registeredStudent) {
            foreach ($this->cardAliases($registeredStudent) as $alias) {
                $cardOwners[$alias][] = $registeredStudent->id;
            }
        }

        $created = 0;

        foreach ($students as $sessions) {

            // Skip students with ambiguous session assignments.
            if ($sessions->count() !== 1) {
                continue;
            }

            $student = $sessions->first();

            // School session has not ended.
            if ($currentTime < $student->end_time) {
                continue;
            }

            $cardIds = $this->cardAliases($student);

            // Skip students without registered cards.
            if (empty($cardIds)) {
                continue;
            }

            // Skip ambiguous card ownership.
            foreach ($cardIds as $cardId) {
                if (count($cardOwners[$cardId] ?? []) !== 1) {
                    continue 2;
                }
            }

            $inserted = DB::transaction(function () use (
                $student,
                $cardIds,
                $today,
                $startOfDay,
                $nextDay
            ) {

                // Use the same student lock as the attendance scanner.
                $lockedStudent = DB::table('students')
                    ->where('id', $student->id)
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->first();

                if (!$lockedStudent) {
                    return false;
                }

                if (strtolower(trim((string) $lockedStudent->status)) !== 'active') {
                    return false;
                }

                // Check whether student already scanned
                // or has an existing absent record today.
                $existingRecord = DB::table('records')
                    ->whereIn(
                        DB::raw('UPPER(TRIM(card_id))'),
                        $cardIds
                    )
                    ->where('time', '>=', $startOfDay)
                    ->where('time', '<', $nextDay)
                    ->where(function ($query) {
                        $query->whereIn('type', ['card', 'pin'])
                            ->orWhereRaw(
                                "LOWER(TRIM(status)) = ?",
                                ['absent']
                            );
                    })
                    ->exists();

                if ($existingRecord) {
                    return false;
                }

                // Retrieve matching Sick / Leave Note.
                $leaveNote = DB::table('student_leave_notes')
                    ->where('student_id', $student->id)
                    ->where('school_id', $student->school_id)
                    ->where('start_date', '<=', $today)
                    ->where('end_date', '>=', $today)
                    ->whereIn('type', ['Sakit', 'Cuti'])
                    ->whereIn('status', ['pending', 'approved'])
                    ->orderByDesc('id')
                    ->first();

                $remarks = null;
                $leaveNoteId = null;

                if ($leaveNote) {
                    $remarks = $leaveNote->type
                        . ' - '
                        . $leaveNote->reason;

                    $leaveNoteId = $leaveNote->id;
                }

                // Prefer short card number if available.
                $cardId = trim((string) $student->short_card_id);

                if ($cardId === '') {
                    $cardId = trim((string) $student->card_id);
                }

                // Create automatic absent record.
                DB::table('records')->insert([
                    'card_id' => substr(strtoupper($cardId), 0, 15),

                    'time' => $today . ' ' . $student->end_time,

                    'nama_pelajar' => $student->name,

                    'type' => 'system',

                    'status' => 'absent',

                    'remarks' => $remarks,

                    'leave_note_id' => $leaveNoteId,
                ]);

                return true;
            });

            if ($inserted) {
                $created++;

                $this->info(
                    "Absent: {$student->name} (ID: {$student->id})"
                );
            }
        }

        $this->info("Absent records created: {$created}");

        return self::SUCCESS;
    }

    private function cardAliases(object $student): array
    {
        return collect([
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
    }
}