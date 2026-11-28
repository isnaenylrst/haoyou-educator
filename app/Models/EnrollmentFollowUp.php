<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentFollowUp extends Model
{
    /** Status riwayat follow up admin. */
    public const STATUSES = [
        'Sudah Dihubungi',
        'Tertarik Lanjut',
        'Pikir-pikir',
        'Akan Bayar',
        'Tidak Lanjut',
    ];

    protected $table = 'enrollment_follow_ups';

    protected $fillable = [
        'enrollment_id',
        'status',
        'followed_up_at',
        'note',
        'created_by',
    ];

    protected $casts = [
        'followed_up_at' => 'date',
    ];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(ClassEnrollment::class, 'enrollment_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}