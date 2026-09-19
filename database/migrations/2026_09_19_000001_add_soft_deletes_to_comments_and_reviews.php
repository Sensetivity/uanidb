<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }

    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }
};
