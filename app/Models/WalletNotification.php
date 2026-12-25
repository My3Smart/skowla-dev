<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WalletNotification extends Model
{
    protected $table = 'wallet_notifications';

    protected $fillable = [
        'user_id',
        'student_id',
        'record_id',
        'type',
        'title',
        'message',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}