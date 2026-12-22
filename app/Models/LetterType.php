<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LetterType extends Model
{
    use HasFactory;

    protected $table = 'letter_types';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** Jenis surat aktif; kalau tabel masih kosong, pakai daftar bawaan. */
    public static function options()
    {
        $types = static::where('is_active', true)->get();

        if ($types->isNotEmpty()) {
            return $types;
        }

        return collect([
            'SURAT_LIBUR' => 'Surat Libur',
            'SURAT_DINAS' => 'Surat Dinas',
            'LOA'         => 'Letter of Acceptance (LOA)',
            'SP1'         => 'Surat Peringatan 1 (SP1)',
            'SP2'         => 'Surat Peringatan 2 (SP2)',
            'SP3'         => 'Surat Peringatan 3 (SP3)',
        ])->map(fn ($name, $code) => (object) ['code' => $code, 'name' => $name, 'description' => null])
          ->values();
    }
}
