<?php

namespace App\Concerns;

use App\Enums\FileType;
use App\Models\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait ManagesFileUploads
{
    public function validateFile(UploadedFile $file, ?string $type = null): bool
    {
        $maxSizeInKb = $this->getMaxFileSizeInKb($type);
        $mimeTypes = $this->getAllowedMimeTypes($type);

        if ($file->getSize() > $maxSizeInKb * 1024) {
            return false;
        }

        if (! in_array($file->getMimeType(), $mimeTypes)) {
            return false;
        }

        return true;
    }

    public function uploadFile(UploadedFile $file, string $disk = 'public_s3', ?string $directory = 'files'): File
    {
        $fileName = $this->generateUniqueFileName($file);
        $path = $file->storeAs($directory, $fileName, $disk);

        $fileType = FileType::fromMimeType($file->getMimeType());

        return File::create([
            'name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'type' => $fileType?->value ?? FileType::Pdf->value,
            'disk' => $disk,
        ]);
    }

    public function deleteFile(File $file): bool
    {
        if (Storage::disk($file->disk)->exists($file->path)) {
            Storage::disk($file->disk)->delete($file->path);
        }

        return $file->delete();
    }

    protected function generateUniqueFileName(UploadedFile $file): string
    {
        $extension = $file->getClientOriginalExtension();
        $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $slug = Str::slug($baseName);

        return $slug.'-'.Str::random(8).'.'.$extension;
    }

    protected function getMaxFileSizeInKb(?string $type = null): int
    {
        return match ($type) {
            'image' => 10240,
            'pdf' => 51200,
            default => 51200,
        };
    }

    protected function getAllowedMimeTypes(?string $type = null): array
    {
        if ($type === 'image') {
            return ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/svg+xml', 'image/webp'];
        }

        if ($type === 'pdf') {
            return ['application/pdf'];
        }

        return FileType::acceptedMimeTypes();
    }

    public function getFileValidationRules(?string $type = null): array
    {
        $maxSizeInKb = $this->getMaxFileSizeInKb($type);
        $mimeTypes = implode(',', $this->getAllowedMimeTypes($type));

        return [
            'required',
            'file',
            "max:{$maxSizeInKb}",
            "mimetypes:{$mimeTypes}",
        ];
    }
}
