<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Teacher extends Model
{
    use HasFactory;

    protected $table = 'teachers';

    protected $fillable = [
        'user_id',
        'name',
        'phone',
        'address',
        'join_date',
        'training_status',
        'status',
    ];

    protected $casts = [
        'join_date' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function classes()
    {
        return $this->hasMany(ClassModel::class);
    }

    // Pertemuan terjadwal milik guru ini (dipakai untuk cek bentrok jadwal)
    public function classSessions()
    {
        return $this->hasMany(ClassSession::class, 'teacher_id');
    }

    public function teachingJournals()
    {
        return $this->hasMany(TeachingJournal::class);
    }

    public function substituteTeachingJournals()
    {
        return $this->hasMany(TeachingJournal::class, 'substitute_teacher_id');
    }

    public function classSchedules()
    {
        return $this->hasMany(ClassSchedule::class, 'teacher_id');
    }

    public function teacherMaterials()
    {
        return $this->hasMany(TeacherMaterial::class);
    }

    public function teacherLeaves()
    {
        return $this->hasMany(TeacherLeave::class);
    }

    public function replacementLeaves()
    {
        return $this->hasMany(TeacherLeave::class, 'replacement_teacher_id');
    }

    public function progressReports()
    {
        return $this->hasMany(ProgressReport::class);
    }

    public function availabilities()
    {
        return $this->hasMany(TeacherAvailability::class);
    }

    public function classTasks()
    {
        return $this->hasMany(ClassTask::class);
    }

    public function consultations()
    {
        return $this->hasMany(Consultation::class);
    }

    public function observations()
    {
        return $this->hasMany(TeacherObservation::class, 'teacher_id');
    }

    public function consultationResults()
    {
        return $this->hasMany(ConsultationResult::class, 'teacher_id');
    }
}