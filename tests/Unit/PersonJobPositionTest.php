<?php

namespace Tests\Unit;

use App\Domain\Catalog\Enums\PersonJobPosition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PersonJobPositionTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function malRoles(): array
    {
        return [
            'plain' => ['Director', 'Режисер'],
            'several words' => ['Director of Photography', 'Оператор-постановник'],
            'hyphen' => ['In-Between Animation', 'Проміжна анімація'],
            'leading digit' => ['2nd Key Animation', 'Друга ключова анімація'],
            'truncated by MAL' => ['Assistant Production Coordinat', 'Помічник координатора виробництва'],
            'unknown role stays as is' => ['Script Doctor', 'Script Doctor'],
        ];
    }

    public function test_every_role_has_its_own_description(): void
    {
        $descriptions = array_map(fn (PersonJobPosition $role): string => $role->getDescription(), PersonJobPosition::cases());

        $this->assertNotContains('', $descriptions);
        $this->assertSame($descriptions, array_unique($descriptions));
        $this->assertNull(PersonJobPosition::descriptionFor('Script Doctor'));
    }

    #[DataProvider('malRoles')]
    public function test_translates_a_role_as_mal_spells_it(string $role, string $label): void
    {
        $this->assertSame($label, PersonJobPosition::labelFor($role));
    }
}
