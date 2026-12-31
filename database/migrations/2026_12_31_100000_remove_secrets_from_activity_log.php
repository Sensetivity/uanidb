<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('activity_log')->where('subject_type', User::class)->update(['properties' => DB::raw(<<<'SQL'
            json_remove(properties, '$.attributes.password', '$.old.password', '$.attributes.remember_token', '$.old.remember_token')
            SQL)]);
    }
};
