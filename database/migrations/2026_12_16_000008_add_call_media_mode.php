<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('llamadas') && ! Schema::hasColumn('llamadas', 'medio')) {
            Schema::table('llamadas', function (Blueprint $table) {
                $table->string('medio', 10)->default('audio');
            });
        }
    }

    public function down(): void
    {
        // Call metadata is retained during rollback; do not drop this column.
    }
};
