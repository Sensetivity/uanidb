<?php

namespace Tests\Feature\Filament;

use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Domain\Catalog\Enums\EpisodeTypeEnum;
use App\Domain\Catalog\Enums\PersonJobPosition;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Domain\Catalog\Enums\ThemeType;
use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Domain\Help\Enums\HelpCategoryEnum;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Colors\ColorManager;
use Tests\TestCase;

class BadgeColorTest extends TestCase
{
    public function test_badges_use_registered_colors_and_reserve_red_for_failures(): void
    {
        $colors = Filament::getPanel('admin')->getColors() + ColorManager::DEFAULT_COLORS;
        $enums = [
            AnimeRelationEnum::class, AnimeStatusEnum::class, AnimeTitleTypeEnum::class, AnimeTypeEnum::class,
            CatalogIssueEnum::class, CharacterRoleEnum::class, DescriptionStatusEnum::class, EpisodeTypeEnum::class,
            HelpCategoryEnum::class, ImportJobTypeEnum::class, ImportSourceEnum::class, ImportStatusEnum::class,
            PersonJobPosition::class, SeasonOfYearEnum::class, ThemeType::class, VoiceLanguageEnum::class,
        ];

        foreach ($enums as $enum) {
            foreach ($enum::cases() as $case) {
                $color = $case instanceof CatalogIssueEnum ? $case->badgeColor() : $case->getColor();
                $label = $enum . '::' . $case->name;
                $this->assertArrayHasKey($color, $colors, $label);
                $failure = in_array($case, [ImportStatusEnum::Failed, CatalogIssueEnum::FailedSync], true);
                $this->assertSame($failure, $colors[$color] === Color::Red, $label);
            }
        }
    }
}
