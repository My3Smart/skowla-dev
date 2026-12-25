<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Student;
use App\Models\WalletNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class WalletNotificationController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Generate attendance notification
    |--------------------------------------------------------------------------
    */

    public function storeAttendance(Request $request)
    {
        // Validate attendance service API key
        $expectedKey = config('services.wallet_notification.api_key');
        $providedKey = $request->header('X-Api-Key', '');

        if (
            !$expectedKey ||
            !hash_equals($expectedKey, $providedKey)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        // Validate request
        $validated = $request->validate([
            'student_id' => 'required|integer|exists:students,id',
            'record_id' => 'required|integer|exists:records,id',
        ]);

        // Find student
        $student = Student::whereNull('deleted_at')
            ->findOrFail($validated['student_id']);

        // Find attendance record
        $record = DB::table('records')
            ->where('id', $validated['record_id'])
            ->first();

        // Only accept card or PIN attendance records
        if (!in_array($record->type, ['card', 'pin'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid attendance type'
            ], 422);
        }

        // Do not send arrival notifications for absent records
        if (strtolower(trim($record->status ?? '')) === 'absent') {
            return response()->json([
                'success' => false,
                'message' => 'Student is marked absent'
            ], 422);
        }

        // Verify the record belongs to the student.
        // The attendance reader may use a shortened card ID.
        $recordCard = strtoupper(trim($record->card_id ?? ''));

        $studentCards = array_filter([
            strtoupper(trim($student->card_id ?? '')),
            strtoupper(trim($student->short_card_id ?? '')),
        ]);

        $matchesCard = false;

        foreach ($studentCards as $card) {
            if (
                $recordCard !== '' &&
                (
                    $card === $recordCard ||
                    (
                        strlen($recordCard) >= 10 &&
                        str_starts_with($card, $recordCard)
                    )
                )
            ) {
                $matchesCard = true;
                break;
            }
        }

        if (!$matchesCard) {
            return response()->json([
                'success' => false,
                'message' => 'Attendance record does not match student'
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Find parents through guardians table
        |--------------------------------------------------------------------------
        */

        $guardianIcs = DB::table('guardians')
            ->where('student_id', $student->id)
            ->whereNotNull('ic')
            ->whereRaw("TRIM(ic) <> ''")
            ->distinct()
            ->pluck('ic');

        $parents = User::role('parent')
            ->whereIn('ic', $guardianIcs)
            ->get();

        if ($parents->isEmpty()) {
            return response()->json([
                'success' => true,
                'message' => 'No registered parent accounts found',
                'notifications_created' => 0,
            ]);
        }

        // Use the actual attendance record time
        try {
            if (empty($record->time)) {
                throw new \Exception('Missing attendance time');
            }

            $attendanceTime = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $record->time,
                'Asia/Kuala_Lumpur'
            );

            if (!$attendanceTime) {
                throw new \Exception('Invalid attendance time');
            }

            $time = $attendanceTime->format('g:i A');
            $date = $attendanceTime->format('d M Y');

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid attendance time'
            ], 422);
        }

        $isLate = strtolower(
            trim($record->status ?? '')
        ) === 'late';

        $title = $isLate
            ? 'Student Late Check-In'
            : 'Student Check-In';

        $message = $student->name .
            ' has checked in at school on ' .
            $date . ' at ' . $time . '.';

        /*
        |--------------------------------------------------------------------------
        | Save notification for every registered parent
        |--------------------------------------------------------------------------
        */

        $rows = [];

        foreach ($parents as $parent) {
            $rows[] = [
                'user_id' => $parent->id,
                'student_id' => $student->id,
                'record_id' => $record->id,
                'type' => 'attendance_check_in',
                'title' => $title,
                'message' => $message,
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // Unique constraint prevents duplicate notifications
        // for the same parent and attendance record.
        $created = DB::table('wallet_notifications')
            ->insertOrIgnore($rows);

        return response()->json([
            'success' => true,
            'message' => 'Attendance notifications processed',
            'student_id' => $student->id,
            'parents_found' => $parents->count(),
            'notifications_created' => $created,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Get parent's notifications
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $notifications = WalletNotification::where(
            'user_id',
            $request->user()->id
        )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'success' => true,
            'notifications' => $notifications,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Get unread notification count
    |--------------------------------------------------------------------------
    */

    public function unreadCount(Request $request)
    {
        $count = WalletNotification::where(
            'user_id',
            $request->user()->id
        )
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'success' => true,
            'unread_count' => $count,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Mark one notification as read
    |--------------------------------------------------------------------------
    */

    public function markAsRead(Request $request, $id)
    {
        $notification = WalletNotification::where(
            'user_id',
            $request->user()->id
        )->findOrFail($id);

        if (!$notification->read_at) {
            $notification->update([
                'read_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Mark all notifications as read
    |--------------------------------------------------------------------------
    */

    public function markAllAsRead(Request $request)
    {
        $updated = WalletNotification::where(
            'user_id',
            $request->user()->id
        )
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'All notifications marked as read',
            'updated' => $updated,
        ]);
    }
}