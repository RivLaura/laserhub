<?php

namespace App\Actions\Experiences;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ValidatePhotoUpload
{
    /**
     * @throws ValidationException
     */
    public function execute(UploadedFile $file): UploadedFile
    {
        Validator::make(
            ['photo' => $file],
            [
                'photo' => [
                    'required',
                    'file',
                    'image',
                    'mimes:'.implode(',', config('photos.allowed_extensions')),
                    'mimetypes:'.implode(',', config('photos.allowed_mime_types')),
                    'max:'.config('photos.max_size_kb'),
                ],
            ],
            [
                'photo.required' => __('experiences.photo_required'),
                'photo.file' => __('experiences.photo_invalid_file'),
                'photo.image' => __('experiences.photo_invalid_image'),
                'photo.mimes' => __('experiences.photo_format'),
                'photo.mimetypes' => __('experiences.photo_media_type'),
                'photo.max' => __('experiences.photo_max_size'),
            ]
        )->validate();

        return $file;
    }
}
