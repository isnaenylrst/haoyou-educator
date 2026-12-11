<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL. Kalau pakai DB lain, kabari saya.
        DB::statement("ALTER TABLE point_logs MODIFY type ENUM('kuning','merah','manual') NOT NULL");
        DB::statement("ALTER TABLE point_logs MODIFY session_date DATE NULL");
        DB::statement("ALTER TABLE point_logs MODIFY points INT NOT NULL");

        Schema::table('point_logs', function ($t) {
            $t->string('note', 255)->nullable()->after('input_role');
        });
    }

    public function down(): void
    {
        Schema::table('point_logs', fn ($t) => $t->dropColumn('note'));
        DB::table('point_logs')->where('type', 'manual')->delete();
        DB::statement("ALTER TABLE point_logs MODIFY type ENUM('kuning','merah') NOT NULL");
        DB::statement("ALTER TABLE point_logs MODIFY session_date DATE NOT NULL");
        DB::statement("ALTER TABLE point_logs MODIFY points INT UNSIGNED NOT NULL");
    }
};