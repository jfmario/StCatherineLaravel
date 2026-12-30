<?php

namespace App\Support;

use App\Enums\ChoirBookPieceType;
use App\Enums\PagePreference;
use App\Models\ChoirBook;
use App\Models\ChoirBookPiece;
use App\Models\MusicLibraryEntry;
use App\Models\TextLibraryEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Throwable;

/**
 * Renders a Choir Book to a single merged PDF: cover, optional instructions, contents, then each piece in order.
 */
class ChoirBookPdf
{
    private const PAGE_NUMBER_HTML = '<div style="text-align: center; font-size: 10pt;">%s</div>';

    /** Distance from the page bottom to the top of the page number, matching the HTML footer. */
    private const PAGE_NUMBER_TOP_OFFSET_MM = 10.6;

    /** @var array<int, string|null> Local temp copies of music library PDFs, keyed by piece id. */
    private array $musicFiles = [];

    /** @var list<string> */
    private array $tempFiles = [];

    /**
     * Where the generated PDF lives on the default disk.
     */
    public static function path(ChoirBook $book): string
    {
        return 'choir-books/'.Str::slug($book->name).'.pdf';
    }

    /**
     * Cache key marking a book whose PDF is currently being generated.
     */
    public static function generatingKey(ChoirBook $book): string
    {
        return 'choir-book-pdf-generating:'.$book->id;
    }

    public function __construct(private ChoirBook $book) {}

    /**
     * Render the book and return the PDF bytes.
     */
    public function render(): string
    {
        try {
            $pieces = $this->book->pieces()->get()->values();
            $texts = TextLibraryEntry::query()
                ->with('components')
                ->whereIn('id', $this->entryIds($pieces, ChoirBookPieceType::TextLibrary, 'text_library_entry_id'))
                ->get()
                ->keyBy('id');
            $musics = MusicLibraryEntry::query()
                ->whereIn('id', $this->entryIds($pieces, ChoirBookPieceType::MusicLibrary, 'music_library_entry_id'))
                ->get()
                ->keyBy('id');

            foreach ($pieces as $piece) {
                if ($piece->type === ChoirBookPieceType::MusicLibrary) {
                    $this->musicFiles[$piece->id] = $this->fetchMusicPdf($musics->get($piece->data['music_library_entry_id'] ?? 0));
                }
            }

            $titles = $pieces->map(fn (ChoirBookPiece $piece): string => $this->title($piece, $texts, $musics))->all();

            // The contents page length must not change between passes, or recto/verso alignment
            // and page numbers would shift, so the first pass only measures where pieces start.
            $measured = $this->build($pieces, $texts, $titles, array_fill(0, count($titles), '000'));

            return $this->build($pieces, $texts, $titles, $measured['starts'])['pdf'];
        } finally {
            foreach ($this->tempFiles as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * @param  Collection<int, ChoirBookPiece>  $pieces
     * @param  Collection<int, TextLibraryEntry>  $texts
     * @param  list<string>  $titles
     * @param  array<int, int|string>  $pageNumbers
     * @return array{pdf: string, starts: array<int, int>}
     */
    private function build(Collection $pieces, Collection $texts, array $titles, array $pageNumbers): array
    {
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
            'default_font_size' => 14,
            'margin_left' => 20,
            'margin_right' => 20,
            'margin_top' => 15,
            'margin_footer' => 6,
        ]);
        $mpdf->SetTitle($this->book->name);
        $mpdf->WriteHTML(view('pdf.choir-book.styles')->render(), HTMLParserMode::HEADER_CSS);

        $mpdf->WriteHTML(view('pdf.choir-book.cover', ['book' => $this->book])->render(), HTMLParserMode::HTML_BODY);

        // Add blank page after cover
        $mpdf->AddPage();

        if (filled($this->book->instructions)) {
            // Instructions start on a recto page, and the contents then start on the next recto page.
            $mpdf->AddPage();
            $mpdf->WriteHTML(view('pdf.choir-book.instructions', ['instructions' => $this->book->instructions])->render(), HTMLParserMode::HTML_BODY);
            $this->alignToPreference($mpdf, PagePreference::Recto);
        }

        // Add TOC without footer
        $mpdf->AddPage();
        $mpdf->WriteHTML(view('pdf.choir-book.contents', [
            'entries' => collect($titles)->map(fn (string $title, int $index): array => [
                'title' => filled($pieces[$index]->toc_name) ? $pieces[$index]->toc_name : $title,
                'page' => $pageNumbers[$index],
                'piece' => $pieces[$index],
            ])->filter(fn (array $entry): bool => ! $entry['piece']->exclude_from_toc)
                ->map(fn (array $entry): array => [
                    'title' => $entry['title'],
                    'page' => $entry['page'],
                ])->all(),
        ])->render(), HTMLParserMode::HTML_BODY);

        // Track the page after TOC to calculate offset for logical page numbers
        $tocEndPage = $mpdf->page;

        // Align to recto (odd page) for first content piece
        $this->alignToPreference($mpdf, PagePreference::Recto);

        // The offset is the number of pages before content starts (excluding the page we're about to add)
        $pageOffset = $mpdf->page;

        // Set up footer with page numbers starting from content
        // Reset page numbering at the first content page so footer matches TOC
        $mpdf->PageNumSubstitutions[] = [
            'from' => $pageOffset + 1,
            'reset' => 1,
            'type' => '1',
            'suppress' => 'off',
        ];

        // The footer is not enabled here: mPDF renders it when a page closes, so enabling it now
        // would number the blank alignment page after the contents (as "4") before page 1.
        $starts = [];

        foreach ($pieces as $index => $piece) {
            $templates = $piece->type === ChoirBookPieceType::MusicLibrary ? $this->importMusicPages($mpdf, $piece) : null;
            $copies = max(1, $piece->copies);

            // Library copies are borrowed as whole leaves, so a repeated piece starts on a fresh leaf
            // and never shares a sheet with the piece before it.
            if ($copies > 1) {
                $this->startNewLeaf($mpdf);
            }

            $this->alignWithFooter($mpdf, $piece->page_preference);

            $copyStartsOnRecto = ($mpdf->page + 1) % 2 === 1;

            for ($copy = 1; $copy <= $copies; $copy++) {
                if ($copy > 1) {
                    $this->alignWithFooter($mpdf, $copyStartsOnRecto ? PagePreference::Recto : PagePreference::Verso);
                }

                $this->writePiece($mpdf, $piece, $texts, $titles[$index], $templates, $starts, $index, $pageOffset, $copy === 1);

                if ($copies > 1) {
                    $this->finishLeaf($mpdf);
                }
            }
        }

        return ['pdf' => $mpdf->OutputBinaryData(), 'starts' => $starts];
    }

    private function enableFooter(Mpdf $mpdf): void
    {
        $mpdf->SetHTMLFooter(sprintf(self::PAGE_NUMBER_HTML, '{PAGENO}'));
    }

    /**
     * Align the next page to a recto/verso preference and restore the footer after any blank page.
     */
    private function alignWithFooter(Mpdf $mpdf, ?PagePreference $preference): void
    {
        $pageBeforeAlignment = $mpdf->page;
        $this->alignToPreference($mpdf, $preference);

        // The footer is rendered when a page closes, so a blank alignment page after imported
        // sheet music needs the footer restored before it is closed by the next page.
        if ($mpdf->page > $pageBeforeAlignment) {
            $this->enableFooter($mpdf);
        }
    }

    /**
     * Start the next page on a new leaf. A leaf is a physical sheet: odd pages are recto, even pages verso.
     */
    private function startNewLeaf(Mpdf $mpdf): void
    {
        $pageBefore = $mpdf->page;

        if (($mpdf->page + 1) % 2 === 0) {
            $mpdf->AddPage();
        }

        if ($mpdf->page > $pageBefore) {
            $this->enableFooter($mpdf);
        }
    }

    /**
     * Finish the current leaf with a blank verso when the last printed page is a recto.
     */
    private function finishLeaf(Mpdf $mpdf): void
    {
        $pageBefore = $mpdf->page;

        if ($mpdf->page % 2 === 1) {
            $mpdf->AddPage();
        }

        if ($mpdf->page > $pageBefore) {
            $this->enableFooter($mpdf);
        }
    }

    /**
     * Write one copy of a piece. The contents page number and bookmark are recorded for the first copy only.
     *
     * @param  Collection<int, TextLibraryEntry>  $texts
     * @param  list<mixed>|null  $templates
     * @param  array<int, int>  $starts
     */
    private function writePiece(
        Mpdf $mpdf,
        ChoirBookPiece $piece,
        Collection $texts,
        string $title,
        ?array $templates,
        array &$starts,
        int $index,
        int $pageOffset,
        bool $recordStart,
    ): void {
        if ($templates === null) {
            $mpdf->AddPage();
            $this->enableFooter($mpdf);

            if ($recordStart) {
                $starts[$index] = (int) ($mpdf->page - $pageOffset);
                $mpdf->Bookmark($title);
            }

            $mpdf->WriteHTML($this->html($piece, $texts, $title), HTMLParserMode::HTML_BODY);

            return;
        }

        foreach ($templates as $position => $template) {
            $size = $mpdf->getTemplateSize($template);
            $mpdf->AddPageByArray([
                'orientation' => $size['width'] > $size['height'] ? 'L' : 'P',
                'sheet-size' => [min($size['width'], $size['height']), max($size['width'], $size['height'])],
            ]);

            // mPDF writes the footer beneath page content, so imported pages (which often have an
            // opaque background or a full-page raster) would hide it. Draw the number on top instead.
            $mpdf->SetHTMLFooter('');

            if ($recordStart && $position === 0) {
                $starts[$index] = (int) ($mpdf->page - $pageOffset);
                $mpdf->Bookmark($title);
            }

            $mpdf->useTemplate($template);
            $mpdf->WriteFixedPosHTML(
                sprintf(self::PAGE_NUMBER_HTML, $mpdf->page - $pageOffset),
                0,
                $mpdf->h - self::PAGE_NUMBER_TOP_OFFSET_MM,
                $mpdf->w,
                5,
                'visible',
            );
        }
    }

    /**
     * Import the requested page range of a piece's sheet music, or null when it cannot be used.
     *
     * @return list<mixed>|null
     */
    private function importMusicPages(Mpdf $mpdf, ChoirBookPiece $piece): ?array
    {
        $file = $this->musicFiles[$piece->id] ?? null;

        if ($file === null) {
            return null;
        }

        try {
            $count = $mpdf->setSourceFile($file);
            $first = max(1, (int) ($piece->data['page_start'] ?? 1));
            $last = min($count, (int) ($piece->data['page_end'] ?? $count));

            if ($first > $last) {
                return null;
            }

            return collect(range($first, $last))->map(fn (int $page): mixed => $mpdf->importPage($page))->all();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * @param  Collection<int, TextLibraryEntry>  $texts
     */
    private function html(ChoirBookPiece $piece, Collection $texts, string $title): string
    {
        $entry = $piece->type === ChoirBookPieceType::TextLibrary
            ? $texts->get($piece->data['text_library_entry_id'] ?? 0)
            : null;

        if ($entry !== null) {
            return view('pdf.choir-book.text', ['entry' => $entry])->render();
        }

        return view('pdf.choir-book.header', [
            'title' => $title,
            'content' => match ($piece->type) {
                ChoirBookPieceType::Header => $piece->data['content'] ?? '',
                default => 'This piece is unavailable.',
            },
        ])->render();
    }

    /**
     * @param  Collection<int, TextLibraryEntry>  $texts
     * @param  Collection<int, MusicLibraryEntry>  $musics
     */
    private function title(ChoirBookPiece $piece, Collection $texts, Collection $musics): string
    {
        return match ($piece->type) {
            ChoirBookPieceType::Header => $piece->data['title'] ?? 'Untitled',
            ChoirBookPieceType::TextLibrary => $texts->get($piece->data['text_library_entry_id'] ?? 0)?->getPdfDisplayName() ?? 'Unavailable text',
            ChoirBookPieceType::MusicLibrary => $musics->get($piece->data['music_library_entry_id'] ?? 0)?->name ?? 'Unavailable music',
        };
    }

    /**
     * @param  Collection<int, ChoirBookPiece>  $pieces
     * @return list<int>
     */
    private function entryIds(Collection $pieces, ChoirBookPieceType $type, string $key): array
    {
        return $pieces->where('type', $type)->map(fn (ChoirBookPiece $piece) => $piece->data[$key] ?? null)->filter()->unique()->values()->all();
    }

    /**
     * Insert a blank page when the next page would fall on the wrong side of the spread.
     * Recto pages are odd-numbered, verso pages even-numbered.
     */
    private function alignToPreference(Mpdf $mpdf, ?PagePreference $preference): void
    {
        if ($preference === null) {
            return;
        }

        $nextPageIsOdd = ($mpdf->page + 1) % 2 === 1;

        if (($preference === PagePreference::Recto) !== $nextPageIsOdd) {
            $mpdf->AddPage();
        }
    }

    /**
     * Copy an entry's sheet music PDF from the music library disk to a local temp file.
     */
    private function fetchMusicPdf(?MusicLibraryEntry $entry): ?string
    {
        if ($entry === null || blank($entry->sheet_music_pdf_path)) {
            return null;
        }

        try {
            $stream = Storage::disk(MusicLibraryMedia::DISK)->readStream($entry->sheet_music_pdf_path);
            $file = tempnam(sys_get_temp_dir(), 'choirbook');
            $this->tempFiles[] = $file;
            file_put_contents($file, $stream);

            return $file;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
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
