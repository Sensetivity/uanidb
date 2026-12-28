<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('studios', function (Blueprint $table): void {
            $table->dropColumn('established_precision');
        });
    }

    public function up(): void
    {
        Schema::table('studios', function (Blueprint $table): void {
            $table->string('established_precision', 5)->nullable()->after('established_at');
        });
    }
};
