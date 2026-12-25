<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration
{
    public function down(): void
    {
        $length = DB::getDriverName() === 'sqlite' ? 'LENGTH(url)' : 'CHAR_LENGTH(url)';

        if (DB::table('anime_external_links')->whereRaw("$length > 255")->exists()) {
            throw new RuntimeException('Cannot restore VARCHAR(255) while longer external URLs exist.');
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement(<<<'SQL'
                ALTER TABLE anime_external_links
                    DROP INDEX anime_external_links_anime_id_url_hash_unique,
                    DROP COLUMN url_hash,
                    MODIFY COLUMN url VARCHAR(255) NOT NULL,
                    ADD UNIQUE INDEX anime_external_links_anime_id_url_unique (anime_id, url)
                SQL);

            return;
        }

        Schema::table('anime_external_links', function (Blueprint $table): void {
            $table->string('url', 255)->change();
        });
    }

    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            // Replace the index in one ALTER so the foreign key stays indexed throughout.
            DB::statement(<<<'SQL'
                ALTER TABLE anime_external_links
                    DROP INDEX anime_external_links_anime_id_url_unique,
                    MODIFY COLUMN url TEXT NOT NULL,
                    ADD COLUMN url_hash BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(url, 256))) STORED INVISIBLE,
                    ADD UNIQUE INDEX anime_external_links_anime_id_url_hash_unique (anime_id, url_hash)
                SQL);

            return;
        }

        Schema::table('anime_external_links', function (Blueprint $table): void {
            $table->text('url')->change();
        });
    }
};
