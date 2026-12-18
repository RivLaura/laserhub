<?php

namespace App\Actions\Experiences;

use Illuminate\Http\UploadedFile;

final readonly class PhotoChange
{
    /**
     * @param  array<array-key, mixed>  $uploads
     * @param  array<array-key, mixed>  $photoIds
     */
    private function __construct(
        public PhotoChangeType $type,
        public array $uploads = [],
        public ?int $photoId = null,
        public ?UploadedFile $replacement = null,
        public ?string $altText = null,
        public ?int $displayOrder = null,
        public array $photoIds = [],
    ) {}

    /** @param array<array-key, mixed> $uploads */
    public static function add(array $uploads): self
    {
        return new self(PhotoChangeType::Add, uploads: $uploads);
    }

    public static function replace(int $photoId, UploadedFile $file, ?string $altText = null, ?int $displayOrder = null): self
    {
        return new self(PhotoChangeType::Replace, photoId: $photoId, replacement: $file, altText: $altText, displayOrder: $displayOrder);
    }

    public static function delete(int $photoId): self
    {
        return new self(PhotoChangeType::Delete, photoId: $photoId);
    }

    /** @param array<array-key, mixed> $photoIds */
    public static function reorder(array $photoIds): self
    {
        return new self(PhotoChangeType::Reorder, photoIds: $photoIds);
    }

    public static function altText(int $photoId, ?string $altText): self
    {
        return new self(PhotoChangeType::AltText, photoId: $photoId, altText: $altText);
    }
}
