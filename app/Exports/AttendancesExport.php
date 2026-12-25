<?php

namespace App\Exports;

use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class AttendancesExport implements FromCollection, WithHeadings
{
    protected int $parentId;

    public function __construct(int $parentId)
    {
        $this->parentId = $parentId;
    }

    public function collection()
    {
        // 1. Retrieve parent's IC.
        $parentIc = DB::table('users')
            ->where('id', $this->parentId)
            ->value('ic');

        if (empty(trim((string) $parentIc))) {
            return collect();
        }

        // 2. Retrieve children linked through guardians.
        $studentIds = DB::table('guardians')
            ->where('ic', $parentIc)
            ->pluck('student_id')
            ->unique();

        $students = Student::whereIn('id', $studentIds)
            ->whereNull('deleted_at')
            ->get();

        $attendanceList = collect();

        foreach ($students as $student) {

            // 3. Retrieve registered card numbers.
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

            if (empty($cardIds)) {
                continue;
            }

            // Exclude ambiguous card numbers.
            $otherCardIds = Student::where('id', '<>', $student->id)
                ->whereNull('deleted_at')
                ->get(['card_id', 'short_card_id'])
                ->flatMap(fn ($other) => [
                    $other->card_id,
                    $other->short_card_id,
                ])
                ->map(fn ($card) => strtoupper(trim((string) $card)))
                ->filter(fn ($card) => $card !== '')
                ->flatMap(fn ($card) => [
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

            // 4. Retrieve attendance from records table.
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

            // 5. Group attendance by date.
            $dailyRecords = $records->groupBy(function ($record) {
                return substr($record->time, 0, 10);
            });

            foreach ($dailyRecords as $date => $dayRecords) {

                $scanRecords = $dayRecords->filter(
                    function ($record) {
                        $status = strtolower(trim(
                            (string) $record->status
                        ));

                        return in_array(
                            $record->type,
                            ['card', 'pin']
                        ) && in_array(
                            $status,
                            ['', 'attend', 'late']
                        );
                    }
                );

                $firstScan = $scanRecords->first();

                $classifiedRecord = $scanRecords->first(
                    function ($record) {
                        return in_array(
                            strtolower(trim(
                                (string) $record->status
                            )),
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

                // Actual attendance takes priority.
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

                // 6. Retrieve synchronized remarks.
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

                $remarks = $remarksRecord->remarks
                    ?? $attendanceRecord->remarks
                    ?? '-';

                // Convert database status to display label.
                $statusLabel = match ($status) {
                    'attend' => 'Present',
                    'late' => 'Late',
                    'absent' => 'Absent',
                    default => 'Unknown',
                };

                // 7. Prepare Excel row.
                $attendanceList->push([
                    'student_name' => $student->name,

                    'check_in' => $firstScan
                        ? substr($firstScan->time, 11, 8)
                        : '-',

                    'check_out' => '-',

                    'date' => $date,

                    'status' => $statusLabel,

                    'remarks' => $remarks,
                ]);
            }
        }

        // 8. Sort latest attendance first.
        return $attendanceList
            ->sortByDesc('date')
            ->values()
            ->map(fn ($row) => [
                $row['student_name'],
                $row['check_in'],
                $row['check_out'],
                $row['date'],
                $row['status'],
                $row['remarks'],
            ]);
    }

    public function headings(): array
    {
        return [
            'Student Name',
            'Check In',
            'Check Out',
            'Date',
            'Status',
            'Remarks',
        ];
    }
}