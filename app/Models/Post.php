<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $slug
 * @property string $content
 * @property string|null $excerpt
 * @property string|null $featured_image_path
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $author
 * @property-read Collection<int, File> $attachments
 * @property-read string|null $featured_image_url
 * @property-read string $summary
 */
class Post extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'slug',
        'content',
        'excerpt',
        'featured_image_path',
        'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    protected static function newFactory(): PostFactory
    {
        return PostFactory::new();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(File::class, 'attachable');
    }

    protected function featuredImageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (blank($this->featured_image_path)) {
                return null;
            }

            return Storage::disk('public_s3')->url($this->featured_image_path);
        });
    }

    protected function summary(): Attribute
    {
        return Attribute::get(function (): string {
            if (filled($this->excerpt)) {
                return $this->excerpt;
            }

            $content = (string) $this->content;

            if (preg_match_all('/<p[^>]*>(.*?)<\/p>/is', $content, $matches)) {
                foreach ($matches[1] as $paragraph) {
                    $text = trim(html_entity_decode(strip_tags($paragraph)));

                    if ($text !== '') {
                        return $text;
                    }
                }
            }

            return trim(html_entity_decode(strip_tags($content)));
        });
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    /**
     * @return array{year: string, month: string, day: string, post: string}
     */
    public function showRouteParameters(): array
    {
        $publishedAt = $this->published_at;

        if ($publishedAt === null) {
            throw new LogicException('A post without a publish date has no public permalink.');
        }

        return [
            'year' => $publishedAt->format('Y'),
            'month' => $publishedAt->format('m'),
            'day' => $publishedAt->format('d'),
            'post' => $this->slug,
        ];
    }

    public function isDraft(): bool
    {
        return ! $this->isPublished();
    }

    public function publish(): void
    {
        $this->published_at = now();
        $this->save();
    }

    public function unpublish(): void
    {
        $this->published_at = null;
        $this->save();
    }

    public static function generateUniqueSlug(string $title, ?int $excludeId = null): string
    {
        $slug = Str::slug($title);
        $originalSlug = $slug;
        $counter = 1;

        while (static::query()
            ->where('slug', $slug)
            ->when($excludeId, fn ($query) => $query->where('id', '!=', $excludeId))
            ->exists()) {
            $slug = "{$originalSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function scopePublished($query)
    {
        return $query->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeDraft($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('published_at')
                ->orWhere('published_at', '>', now());
        });
    }

    public function scopeLatest($query)
    {
        return $query->orderBy('published_at', 'desc')->orderBy('created_at', 'desc');
    }
}
