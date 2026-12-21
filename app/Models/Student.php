<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'candidate_student_id',
        'user_id',
        'current_level_id',
        'name',
        'points',
        'join_date',
        'status',
        'admin_note',
    ];

    protected $casts = [
        'join_date' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function candidateStudent()
    {
        return $this->belongsTo(CandidateStudent::class);
    }

    public function enrollments()
    {
        return $this->hasMany(ClassEnrollment::class);
    }

    public function activeEnrollment()
    {
        return $this->hasOne(ClassEnrollment::class)
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->latestOfMany('enrollment_date');
    }

    /**
     * Enrollment terbaru apa pun statusnya (selain Cancelled). Dipakai untuk menampilkan
     * program terakhir siswa yang sudah tidak punya program aktif (selesai / expired).
     */
    public function lastEnrollment()
    {
        return $this->hasOne(ClassEnrollment::class)
            ->where('status', '!=', 'Cancelled')
            ->latestOfMany(['enrollment_date' => 'max', 'id' => 'max']);
    }

    /** Semua program yang sedang diikuti (siswa bisa mengikuti lebih dari satu program bersamaan). */
    public function activeEnrollments()
    {
        return $this->hasMany(ClassEnrollment::class)
            ->whereIn('status', ['Active', 'Waiting Class'])
            ->orderByDesc('enrollment_date');
    }

    public function progressReports()
    {
        return $this->hasMany(ProgressReport::class);
    }

    public function payments()
    {
        return $this->hasManyThrough(
            Payment::class,
            ClassEnrollment::class,
            'student_id',
            'enrollment_id',
            'id',
            'id'
        );
    }

    public function replacementSessions()
    {
        return $this->hasManyThrough(
            ClassSession::class,
            ClassEnrollment::class,
            'student_id',
            'class_enrollment_id',
            'id',
            'id'
        )
            ->where('kind', 'Replacement')
            ->withTrashedParents();
    }

    public function attendances()
    {
        return $this->hasManyThrough(
            Attendance::class,
            TeachingJournal::class,
        );
    }

    public function getAgeAttribute()
    {
        $birthDate = $this->candidateStudent?->birth_date;
        return $birthDate ? \Carbon\Carbon::parse($birthDate)->age : null;
    }

    public function currentLevel()
    {
        return $this->belongsTo(ProgramLevel::class, 'current_level_id');
    }

    public function learningRequests()
    {
        return $this->hasMany(StudentLearningRequest::class, 'student_id');
    }
    public function pointLogs()
{
    return $this->hasMany(PointLog::class)->latest('session_date')->latest('id');
}
}