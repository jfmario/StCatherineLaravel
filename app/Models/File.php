<?php

namespace App\Models;

use App\Enums\FileType;
use Database\Factories\FileFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $name
 * @property string $path
 * @property string $mime_type
 * @property int $size
 * @property FileType $type
 * @property string $disk
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model $attachable
 * @property-read string $url
 */
class File extends Model
{
    use HasFactory;

    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'name',
        'path',
        'mime_type',
        'size',
        'type',
        'disk',
    ];

    protected $casts = [
        'type' => FileType::class,
        'size' => 'integer',
    ];

    protected static function newFactory(): FileFactory
    {
        return FileFactory::new();
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    protected function url(): Attribute
    {
        return Attribute::get(function (): string {
            return Storage::disk($this->disk)->url($this->path);
        });
    }

    public function isImage(): bool
    {
        return $this->type === FileType::Image;
    }

    public function isPdf(): bool
    {
        return $this->type === FileType::Pdf;
    }

    public function getHumanReadableSize(): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = $this->size;

        for ($i = 0; $bytes >= 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2).' '.$units[$i];
    }

    public static function createFromUpload(UploadedFile $upload, string $disk = 'public_s3'): self
    {
        $path = $upload->store('files', $disk);

        $fileType = FileType::fromMimeType($upload->getMimeType());

        return static::create([
            'name' => $upload->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'type' => $fileType?->value ?? FileType::Pdf->value,
            'disk' => $disk,
        ]);
    }
}
