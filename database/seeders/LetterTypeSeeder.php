<?php

namespace Database\Seeders;

use App\Models\LetterType;
use Illuminate\Database\Seeder;

class LetterTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'SURAT_LIBUR', 'name' => 'Surat Libur',              'description' => 'Pemberitahuan hari libur'],
            ['code' => 'SURAT_DINAS', 'name' => 'Surat Dinas',              'description' => 'Surat resmi untuk keperluan dinas'],
            ['code' => 'LOA',         'name' => 'LoA',                      'description' => 'Letter of Acceptance'],
            ['code' => 'SP1',         'name' => 'Surat Peringatan 1 (SP1)', 'description' => 'Peringatan pertama'],
            ['code' => 'SP2',         'name' => 'Surat Peringatan 2 (SP2)', 'description' => 'Peringatan kedua'],
            ['code' => 'SP3',         'name' => 'Surat Peringatan 3 (SP3)', 'description' => 'Peringatan ketiga'],
        ];

        foreach ($types as $type) {
            LetterType::updateOrCreate(
                ['code' => $type['code']],
                $type + ['is_active' => true]
            );
        }
    }
}