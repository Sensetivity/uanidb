<?php

namespace Tests\Unit\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum as Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DescriptionStatusEnumTest extends TestCase
{
    /**
     * @param list<Status> $allowed
     */
    #[DataProvider('transitions')]
    public function test_only_listed_transitions_are_allowed(Status $from, array $allowed): void
    {
        foreach (Status::cases() as $to) {
            $this->assertSame(in_array($to, $allowed, true), $from->canBecome($to), "{$from->name} -> {$to->name}");
        }

        $this->assertSame($allowed === [], $from->isFinal());
    }

    /**
     * @return array<string, array{Status, list<Status>}>
     */
    public static function transitions(): array
    {
        return [
            'queued' => [Status::Queued, [Status::InProgress, Status::Rejected]],
            'in progress' => [Status::InProgress, [Status::InProgress, Status::InReview, Status::InsufficientData, Status::Queued, Status::Rejected]],
            'in review' => [Status::InReview, [Status::Approved, Status::Returned, Status::Rejected]],
            'returned' => [Status::Returned, [Status::InProgress, Status::Rejected]],
            'approved' => [Status::Approved, [Status::InReview, Status::Published, Status::Rejected]],
            'insufficient data' => [Status::InsufficientData, []],
            'rejected' => [Status::Rejected, []],
            'published' => [Status::Published, []],
        ];
    }
}
