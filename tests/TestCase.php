<?php

namespace Tests;

use App\Domain\AnimeDescriptions\Sources\SourceCollector;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // Every import collects sources afterwards, and the sync queue would contact real sites at once.
        $this->mock(SourceCollector::class)->allows('collect')->andReturnFalse();
    }
}
