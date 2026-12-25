<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Arr;
use Spatie\MediaLibrary\HasMedia;

/**
 * Moves the image uploaded through a create or edit form into the record's media collection.
 */
trait SavesUploadedImage
{
    private ?string $uploadedImagePath = null;

    protected function afterCreate(): void
    {
        $this->saveUploadedImage();
    }

    protected function afterSave(): void
    {
        $this->saveUploadedImage();
    }

    protected function imageCollection(): string
    {
        return 'main_image';
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->pullUploadedImage($data);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->pullUploadedImage($data);
    }

    private function imageField(): string
    {
        return $this->imageCollection() . '_upload';
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function pullUploadedImage(array $data): array
    {
        $this->uploadedImagePath = Arr::pull($data, $this->imageField());

        return $data;
    }

    private function saveUploadedImage(): void
    {
        $record = $this->getRecord();
        if (! $this->uploadedImagePath || ! $record instanceof HasMedia) {
            return;
        }

        $record->addMediaFromDisk($this->uploadedImagePath, 'public')->toMediaCollection($this->imageCollection());

        // The file has moved, so the next save of this page must not process it again.
        $this->uploadedImagePath = null;
        $this->data[$this->imageField()] = [];
    }
}
