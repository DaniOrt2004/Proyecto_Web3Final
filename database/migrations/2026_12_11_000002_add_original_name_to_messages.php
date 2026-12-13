<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mensajes') && !Schema::hasColumn('mensajes', 'nombre_archivo')) {
            Schema::table('mensajes', function (Blueprint $table) {
                $table->string('nombre_archivo', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mensajes') && Schema::hasColumn('mensajes', 'nombre_archivo')) {
            Schema::table('mensajes', fn (Blueprint $table) => $table->dropColumn('nombre_archivo'));
        }
    }
};
