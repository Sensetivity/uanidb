<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('studios', function (Blueprint $table): void {
            $table->dropColumn(['established_at', 'details_synced_at']);
        });
    }

    public function up(): void
    {
        Schema::table('studios', function (Blueprint $table): void {
            $table->date('established_at')->nullable()->after('website');
            $table->timestamp('details_synced_at')->nullable()->after('established_at');
        });
    }
};
