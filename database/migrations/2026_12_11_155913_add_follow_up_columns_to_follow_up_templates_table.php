<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_up_templates', function (Blueprint $t) {
            if (! Schema::hasColumn('follow_up_templates', 'target')) {
                $t->string('target')->default('calon_siswa')->after('category');
            }
            if (! Schema::hasColumn('follow_up_templates', 'status_trigger')) {
                $t->string('status_trigger')->nullable()->after('target');
            }
            if (! Schema::hasColumn('follow_up_templates', 'message_body')) {
                $t->text('message_body')->nullable()->after('description');
            }
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_templates', function (Blueprint $t) {
            foreach (['target', 'status_trigger', 'message_body'] as $col) {
                if (Schema::hasColumn('follow_up_templates', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};