<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('citas')
            || ! Schema::hasColumn('citas', 'fecha_hora_inicio')
            || ! Schema::hasColumn('citas', 'fecha_hora_fin')) {
            return;
        }

        Schema::table('citas', function (Blueprint $table) {
            $table->dateTime('fecha_hora_inicio')->nullable()->change();
            $table->dateTime('fecha_hora_fin')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep consultation records valid if they were created without a date or time.
    }
};
