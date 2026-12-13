
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_packages', function (Blueprint $table) {
            $table->string('gabungan_kelompok', 50)->nullable();
            $table->decimal('gabungan_harga', 12, 2)->nullable();
            $table->decimal('gabungan_cicilan', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('program_packages', function (Blueprint $table) {
            $table->dropColumn([
                'gabungan_kelompok',
                'gabungan_harga',
                'gabungan_cicilan',
            ]);
        });
    }
};
