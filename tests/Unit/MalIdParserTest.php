<?php

namespace Tests\Unit;

use App\Services\AnimeImport\MalIdParser;
use PHPUnit\Framework\TestCase;

class MalIdParserTest extends TestCase
{
    public function test_mixed_mal_entries_keep_order_and_rejected_values(): void
    {
        $this->assertSame(
            [[52991, 5114], ['xyz', '-1', '4294967296']],
            MalIdParser::parseEntries("52991, https://myanimelist.net/anime/5114 52991 xyz;\n-1 4294967296"),
        );
    }

    public function test_only_valid_anime_links_and_positive_unsigned_ids_are_accepted(): void
    {
        $this->assertSame(4294967295, MalIdParser::parse('4294967295'));
        $this->assertSame(42, MalIdParser::parse('http://www.myanimelist.net/anime.php?id=42&ref=test'));
        $this->assertNull(MalIdParser::parse('https://myanimelist.net/manga/42'));
        $this->assertNull(MalIdParser::parse('https://example.com/anime/42'));
        $this->assertNull(MalIdParser::parse('0'));
    }
}
