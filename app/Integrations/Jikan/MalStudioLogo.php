<?php

namespace App\Integrations\Jikan;

final class MalStudioLogo
{
    /**
     * MAL shows a stub picture for studios without a logo.
     */
    public static function realUrl(?string $url): ?string
    {
        $isStub = str_contains((string) $url, '/company_no_picture') || str_contains((string) $url, '/apple-touch-icon');

        return $isStub || blank($url) ? null : $url;
    }
}
