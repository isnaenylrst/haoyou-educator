<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_templates', function (Blueprint $table) {
            $table->id();

            $table->string('template_name');
            $table->string('category');

            // Target follow up
            $table->string('target')->default('calon_siswa'); // calon_siswa | siswa

            // Pemicu status untuk target siswa
            $table->string('status_trigger')->nullable();

            // Deskripsi dan isi pesan
            $table->text('description')->nullable();
            $table->text('message_body')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_templates');
    }
};