<?php

namespace App\Domain\AnimeImport\Enums;

enum ImportQueueEnum: string
{
    case Imports = 'imports';
    case Media = 'media';
    case Translations = 'translations';

    public function queue(): ?string
    {
        return config('queue.split_workers') ? $this->value : null;
    }
}
