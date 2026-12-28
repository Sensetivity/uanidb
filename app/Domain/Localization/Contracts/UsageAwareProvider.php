<?php

namespace App\Domain\Localization\Contracts;

use App\Domain\Localization\Dto\TranslationUsage;

interface UsageAwareProvider extends TranslationProvider
{
    /**
     * Get the API usage for the current billing period.
     */
    public function getUsage(): TranslationUsage;
}
