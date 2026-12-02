<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SchoolGrade extends Model
{
    protected $fillable = [
        'school_id',
        'grade_name',
        'is_active',
        'school_session_id',
    ];

    public function classes()
    {
        return $this->hasMany(SchoolClass::class, 'school_grade_id');
    }

    public function schoolSession()
    {
        return $this->belongsTo(
            SchoolSession::class,
            'school_session_id'
        );
    }

}
