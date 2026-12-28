<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('import_logs', function (Blueprint $table): void {
            $table->dropIndex('import_logs_mal_id_job_type_index');
        });
    }

    /**
     * Import reservations look up and lock the log rows of one MAL ID.
     */
    public function up(): void
    {
        Schema::table('import_logs', function (Blueprint $table): void {
            $table->index(['mal_id', 'job_type'], 'import_logs_mal_id_job_type_index');
        });
    }
};
