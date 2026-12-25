<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentLeaveNote extends Model
{
    protected $table = 'student_leave_notes';

    protected $fillable = [
        'student_id',
        'user_id',
        'school_id',
        'type',
        'start_date',
        'end_date',
        'reason',
        'mc_text',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function parent()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}