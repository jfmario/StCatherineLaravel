<?php

namespace App\Support;

use App\Enums\CongregationBookletEntryType;
use App\Models\CongregationBooklet;
use App\Models\CongregationBookletEntry;
use App\Models\TextLibraryEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;

/**
 * Renders a congregation booklet for a print vendor: letter pages, flowing text, and a signature divisible by 4.
 */
class CongregationBookletPdf
{
    private const PAGE_NUMBER_HTML = '<div style="text-align: center; font-size: 12pt;">%s</div>';

    public function __construct(private CongregationBooklet $booklet) {}

    /**
     * Where the generated PDF lives on the default disk.
     */
    public static function path(CongregationBooklet $booklet): string
    {
        return 'congregation-booklets/'.Str::slug($booklet->name).'.pdf';
    }

    /**
     * Cache key marking a booklet whose PDF is currently being generated.
     */
    public static function generatingKey(CongregationBooklet $booklet): string
    {
        return 'congregation-booklet-pdf-generating:'.$booklet->id;
    }

    /**
     * Render the booklet and return the PDF bytes.
     */
    public function render(): string
    {
        $entries = $this->booklet->entries()->get()->values();
        $texts = TextLibraryEntry::query()
            ->with('components')
            ->whereIn('id', $this->textLibraryIds($entries))
            ->get()
            ->keyBy('id');

        $mpdf = new Mpdf([
            'format' => 'Letter',
            'tempDir' => $this->tempDir(),
            'fontdata' => [
                // Times New Roman is proprietary; FreeSerif ships with mPDF as a Times-style serif.
                'timesnewroman' => [
                    'R' => 'FreeSerif.ttf',
                    'B' => 'FreeSerifBold.ttf',
                    'I' => 'FreeSerifItalic.ttf',
                    'BI' => 'FreeSerifBoldItalic.ttf',
                ],
            ],
            'default_font' => 'timesnewroman',
            'default_font_size' => 16,
            'margin_left' => 20,
            'margin_right' => 20,
            'margin_top' => 15,
            'margin_bottom' => 20,
            'margin_footer' => 8,
        ]);
        $mpdf->SetTitle($this->booklet->name);
        $mpdf->WriteHTML(view('pdf.congregation-booklet.styles')->render(), HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML(view('pdf.congregation-booklet.cover', ['booklet' => $this->booklet])->render(), HTMLParserMode::HTML_BODY);

        // Inside front cover. Closed with no footer because numbering has not been enabled yet.
        $mpdf->AddPage();

        // Description is physical page 3 and printed page 1.
        $mpdf->AddPage();
        $mpdf->PageNumSubstitutions[] = [
            'from' => 3,
            'reset' => 1,
            'type' => '1',
            'suppress' => 'off',
        ];
        $this->enableFooter($mpdf);
        $mpdf->WriteHTML(view('pdf.congregation-booklet.description', [
            'description' => $this->booklet->description,
        ])->render(), HTMLParserMode::HTML_BODY);

        // Blank page after the description. Content must start on the next page so this one stays blank.
        $mpdf->AddPage();

        if ($entries->isNotEmpty()) {
            $mpdf->AddPage();
            $mpdf->WriteHTML(view('pdf.congregation-booklet.entries', [
                'entries' => $entries,
                'texts' => $texts,
            ])->render(), HTMLParserMode::HTML_BODY);
        }

        $this->appendBackMatter($mpdf);

        return $mpdf->OutputBinaryData();
    }

    /**
     * Add the fewest pages that make the total divisible by 4, ending with two unnumbered blank covers.
     *
     * mPDF draws a footer when a page closes, so the footer stays on until the last numbered page has closed.
     */
    private function appendBackMatter(Mpdf $mpdf): void
    {
        $padding = match ($mpdf->page % 4) {
            0 => 4,
            1 => 3,
            2 => 2,
            3 => 5,
        };

        $numberedBlanks = $padding - 2;

        for ($index = 0; $index < $numberedBlanks; $index++) {
            $mpdf->AddPage();
        }

        $mpdf->AddPage();
        $mpdf->SetHTMLFooter('');
        $mpdf->AddPage();
    }

    private function enableFooter(Mpdf $mpdf): void
    {
        $mpdf->SetHTMLFooter(sprintf(self::PAGE_NUMBER_HTML, '{PAGENO}'));
    }

    /**
     * @param  Collection<int, CongregationBookletEntry>  $entries
     * @return list<int>
     */
    private function textLibraryIds(Collection $entries): array
    {
        return $entries
            ->where('type', CongregationBookletEntryType::TextLibrary)
            ->map(fn (CongregationBookletEntry $entry): mixed => $entry->data['text_library_entry_id'] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function tempDir(): string
    {
        $directory = storage_path('framework/cache/mpdf');

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        return $directory;
    }
}
