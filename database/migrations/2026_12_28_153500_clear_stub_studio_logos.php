<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration
{
    /**
     * MAL's "no picture" stub was saved as a logo.
     */
    public function up(): void
    {
        DB::table('studios')
            ->where('source_logo_url', 'like', '%/company\_no\_picture.png')
            ->update(['source_logo_url' => null]);
    }
};
