<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_enrollments', function (Blueprint $table) {
            // Terpisah dari kolom notes (notes tampil di invoice)
            $table->text('admin_note')->nullable();
        });

        // Catatan lama dipindahkan ke pendaftaran terakhir tiap siswa
        DB::statement('
            UPDATE class_enrollments e
            JOIN students s ON s.id = e.student_id
            JOIN (SELECT student_id, MAX(id) AS id FROM class_enrollments GROUP BY student_id) last ON last.id = e.id
            SET e.admin_note = s.admin_note
        ');
    }

    public function down(): void
    {
        Schema::table('class_enrollments', fn (Blueprint $table) => $table->dropColumn('admin_note'));
    }
};