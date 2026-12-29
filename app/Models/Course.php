<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Course extends Model
{
    use HasFactory;

    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
    ];

    /** 早期的社課只有 date，之後改用 start_date */
    public function displayDate(): string
    {
        $date = $this->start_date ?? $this->date;

        return $date ? Carbon::parse($date)->format('Y.m.d') : '';
    }

    public function courseRecord(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CourseRecord::class);
    }

    public function users(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_records', 'course_id', 'user_id');
    }
}

