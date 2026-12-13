<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_schedules', function (Blueprint $table) {
            $table->foreignId('teacher_id')->nullable()->after('class_id')->constrained('teachers')->nullOnDelete();
        });

        Schema::table('class_teacher_offers', function (Blueprint $table) {
            $table->foreignId('class_schedule_id')->nullable()->after('class_id')->constrained('class_schedules')->cascadeOnDelete();
            // Index baru dibuat dulu, baru yang lama dihapus (FK class_id butuh index)
            $table->unique(['class_id', 'teacher_id', 'class_schedule_id'], 'cto_class_teacher_schedule_unique');
        });

        // Cek nama index lama di database; sesuaikan atau hapus blok ini kalau tidak ada
        Schema::table('class_teacher_offers', function (Blueprint $table) {
            $table->dropUnique(['class_id', 'teacher_id']);
        });

        // Data lama: semua jadwal diisi guru kelas yang sekarang
        DB::statement('UPDATE class_schedules s JOIN classes c ON c.id = s.class_id SET s.teacher_id = c.teacher_id');
    }
};