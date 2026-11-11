<?php

use App\Actions\Experiences\ValidatePhotoUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

it('accepts a valid jpeg image', function () {
    $file = UploadedFile::fake()->image('photo.jpg', 1200, 800)->size(1024);

    $validated = app(ValidatePhotoUpload::class)->execute($file);

    expect($validated)->toBe($file);
});

it('accepts a valid png image', function () {
    $file = UploadedFile::fake()->image('photo.png', 1200, 800)->size(1024);

    $validated = app(ValidatePhotoUpload::class)->execute($file);

    expect($validated)->toBe($file);
});

it('rejects a non image file', function () {
    $file = UploadedFile::fake()->create(
        'document.pdf',
        1024,
        'application/pdf'
    );

    app(ValidatePhotoUpload::class)->execute($file);
})->throws(ValidationException::class);

it('rejects an unsupported image format', function () {
    $file = UploadedFile::fake()->create(
        'photo.gif',
        1024,
        'image/gif'
    );

    app(ValidatePhotoUpload::class)->execute($file);
})->throws(ValidationException::class);

it('rejects an image larger than the configured maximum size', function () {
    $file = UploadedFile::fake()->image('photo.jpg')->size(5121);

    app(ValidatePhotoUpload::class)->execute($file);
})->throws(ValidationException::class);
