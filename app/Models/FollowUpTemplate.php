<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FollowUpTemplate extends Model
{
    use HasFactory;

    /** Status pemicu untuk siswa yang belum pernah di-follow up (belum ada baris di enrollment_follow_ups). */
    public const FIRST_CONTACT = 'Belum Dihubungi';

    public const TARGETS = [
        'calon_siswa' => 'Calon Siswa',
        'siswa'       => 'Siswa',
    ];

    /** Placeholder yang dikenali sistem beserta contoh nilainya (untuk pratinjau di halaman template). */
    public const PLACEHOLDERS = [
        'nama'        => 'Budi Santoso',
        'program'     => 'HSK 1',
        'tanggal'     => '12 Des 2026',
        'jam'         => '16.00',
        'guru'        => 'Laoshi Lin',
        'ruangan'     => 'Beijing',
        'nominal'     => 'Rp 1.500.000',
        'jatuh_tempo' => '20 Des 2026',
        'nama_admin'  => 'Admin Haoyou',
    ];

    protected $table = 'follow_up_templates';

    public $timestamps = false;

    protected $fillable = [
        'template_name',
        'category',
        'target',
        'status_trigger',
        'description',
        'message_body',
    ];

    public function followUps()
    {
        return $this->hasMany(FollowUp::class);
    }

    /** Pilihan status pemicu untuk template siswa: belum dihubungi + semua status siswa (diatur di halaman Template Follow Up). */
    public static function statusTriggers(): array
    {
        return array_merge([self::FIRST_CONTACT], FollowUpStatus::names('siswa'));
    }

    /** Isi pesan dengan placeholder diganti, mis. render(['nama' => 'Budi', 'program' => 'HSK 1']). */
    public function render(array $vars): string
    {
        $search = array_map(fn ($key) => '{' . $key . '}', array_keys($vars));

        return str_replace($search, array_values($vars), $this->message_body ?? '');
    }
}