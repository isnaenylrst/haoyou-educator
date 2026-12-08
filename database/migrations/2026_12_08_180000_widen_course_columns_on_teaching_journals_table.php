<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teaching_journals', function (Blueprint $table) {
            $table->string('course_type', 100)->nullable()->change();
            $table->string('course_level', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('teaching_journals', function (Blueprint $table) {
            $table->string('course_type', 20)->nullable()->change();
            $table->string('course_level', 50)->nullable()->change();
        });
    }
};
