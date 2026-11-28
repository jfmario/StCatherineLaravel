<?php

namespace App\Jobs;

use App\Models\ChoirBook;
use App\Support\ChoirBookPdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateChoirBookPdf implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(public ChoirBook $choirBook) {}

    /**
     * Render the book and store it on the default disk, replacing any earlier copy.
     */
    public function handle(): void
    {
        try {
            Storage::put(ChoirBookPdf::path($this->choirBook), (new ChoirBookPdf($this->choirBook))->render());
        } finally {
            Cache::forget(ChoirBookPdf::generatingKey($this->choirBook));
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::forget(ChoirBookPdf::generatingKey($this->choirBook));
    }
}
