<?php

namespace App\Jobs;

use App\Models\CongregationBooklet;
use App\Support\CongregationBookletPdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateCongregationBookletPdf implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(public CongregationBooklet $congregationBooklet) {}

    /**
     * Render the booklet and store it on the default disk, replacing any earlier copy.
     */
    public function handle(): void
    {
        try {
            Storage::put(
                CongregationBookletPdf::path($this->congregationBooklet),
                (new CongregationBookletPdf($this->congregationBooklet))->render(),
            );
        } finally {
            Cache::forget(CongregationBookletPdf::generatingKey($this->congregationBooklet));
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::forget(CongregationBookletPdf::generatingKey($this->congregationBooklet));
    }
}
