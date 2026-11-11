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
                'photo.required' => 'Debe seleccionar una imagen.',
                'photo.file' => 'El archivo seleccionado no es válido.',
                'photo.image' => 'El archivo debe ser una imagen válida.',
                'photo.mimes' => 'La imagen debe estar en formato JPG, JPEG, PNG o WEBP.',
                'photo.mimetypes' => 'El tipo de archivo de la imagen no está permitido.',
                'photo.max' => 'La imagen no puede superar los 5 MB.',
            ]
        )->validate();

        return $file;
    }
}
