<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('disponibilidad_abogado') && ! Schema::hasColumn('disponibilidad_abogado', 'duracion_minutos')) {
            Schema::table('disponibilidad_abogado', function (Blueprint $table) {
                $table->unsignedSmallInteger('duracion_minutos')->default(60);
            });
        }
    }

    public function down(): void
    {
        // Keep configured appointment durations when rolling back code.
    }
};
