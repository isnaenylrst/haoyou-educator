<?php

use App\Models\CandidateStudent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('target', 20);                 // calon_siswa | siswa
            $table->string('name', 100);
            $table->string('color', 20)->default('yellow'); // yellow | green | red
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['target', 'name']);
        });

        $now = now();

        // Status siswa: dari konstanta lama EnrollmentFollowUp::STATUSES
        $siswa = [
            'Sudah Dihubungi' => 'yellow',
            'Tertarik Lanjut' => 'green',
            'Pikir-pikir'     => 'yellow',
            'Akan Bayar'      => 'green',
            'Tidak Lanjut'    => 'red',
        ];

        // Status calon siswa: 'Pending' dipakai follow up pertama saat lead dibuat
        $calon = ['Pending' => 'yellow'];

        // Status yang sudah terlanjur ada di riwayat ikut dimasukkan supaya data lama tetap valid
        foreach (DB::table('enrollment_follow_ups')->distinct()->pluck('status') as $name) {
            $siswa[$name] ??= 'yellow';
        }

        foreach (DB::table('follow_ups')->where('followupable_type', CandidateStudent::class)->distinct()->pluck('status') as $name) {
            $calon[$name] ??= 'yellow';
        }

        foreach (['siswa' => $siswa, 'calon_siswa' => $calon] as $target => $list) {
            $order = 1;

            foreach ($list as $name => $color) {
                DB::table('follow_up_statuses')->insert([
                    'target'     => $target,
                    'name'       => $name,
                    'color'      => $color,
                    'sort_order' => $order++,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Kolom status harus berupa teks bebas, bukan ENUM, supaya status baru bisa disimpan (MySQL)
        if (DB::getDriverName() === 'mysql') {
            foreach (['follow_ups' => " DEFAULT 'Pending'", 'enrollment_follow_ups' => ''] as $tableName => $default) {
                $col = DB::selectOne("SHOW COLUMNS FROM {$tableName} WHERE Field = 'status'");

                if ($col && str_starts_with(strtolower($col->Type), 'enum')) {
                    DB::statement("ALTER TABLE {$tableName} MODIFY status VARCHAR(100) NOT NULL{$default}");
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_statuses');
    }
};