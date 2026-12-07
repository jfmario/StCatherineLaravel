<?php

use App\Enums\FileType;
use App\Models\File;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('file type is correctly determined from mime type', function () {
    expect(FileType::fromMimeType('image/jpeg'))->toBe(FileType::Image);
    expect(FileType::fromMimeType('image/png'))->toBe(FileType::Image);
    expect(FileType::fromMimeType('application/pdf'))->toBe(FileType::Pdf);
    expect(FileType::fromMimeType('text/plain'))->toBeNull();
});

test('file can be created from upload', function () {
    Storage::fake('public_s3');

    $upload = UploadedFile::fake()->image('test.jpg');
    $file = File::createFromUpload($upload);

    expect($file)->toBeInstanceOf(File::class);
    expect($file->name)->toBe('test.jpg');
    expect($file->type)->toBe(FileType::Image);
    expect($file->disk)->toBe('public_s3');

    Storage::disk('public_s3')->assertExists($file->path);
});

test('file size is formatted correctly', function () {
    $file = File::factory()->make(['size' => 1024]);
    expect($file->getHumanReadableSize())->toBe('1 KB');

    $file = File::factory()->make(['size' => 1024 * 1024]);
    expect($file->getHumanReadableSize())->toBe('1 MB');

    $file = File::factory()->make(['size' => 500]);
    expect($file->getHumanReadableSize())->toBe('500 B');
});

test('accepted mime types are correct', function () {
    $mimeTypes = FileType::acceptedMimeTypes();

    expect($mimeTypes)->toContain('image/jpeg');
    expect($mimeTypes)->toContain('image/png');
    expect($mimeTypes)->toContain('application/pdf');
});

test('file type helpers work correctly', function () {
    $imageFile = File::factory()->image()->make();
    expect($imageFile->isImage())->toBeTrue();
    expect($imageFile->isPdf())->toBeFalse();

    $pdfFile = File::factory()->pdf()->make();
    expect($pdfFile->isPdf())->toBeTrue();
    expect($pdfFile->isImage())->toBeFalse();
});
