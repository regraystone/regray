<?php

namespace App\Services\QuotationLetter;

use App\Models\InquiryFile;
use App\Models\Stone;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A quotation letter as a PDF, written on the studio's own template:
 * resources/templates/quotation-letter.pdf, made from Quotation Letter
 * Template.pdf with its placeholders taken out (see CHANGES.md).
 *
 * The template's three pages are the backgrounds:
 *   1. the cover: To, Subject, Date, Location, By (the sales person, then
 *      the technical person), Dear …, and the opening message;
 *   2. the header alone: under SCOPE OF THE PROJECT, each project (its
 *      inspiration photo beside its stone cards, then its price table), then
 *      the cost summary (the stones, a row per project, the fees and the
 *      total), onto as many more of it as they need;
 *   3. the terms and conditions, the contact sentence (the owner's landline,
 *      cellular number and email), the owner under BEST REGARDS, and
 *      CONFORME with the client's name.
 * Every place below is in points from the page's top left, measured from
 * the template, and the fonts are Helvetica, the same widths as the
 * template's Liberation Sans.
 *
 * Besides the PDF, it gives back where it wrote each value (`fields`), for
 * the editor, which shows the PDF and lets each value be changed where it
 * is printed. With `$markers` (the editor's preview, never a saved letter) a
 * blank value is shown as the template's grey placeholder, "[Unit Price]",
 * so there is something to click.
 *
 * @phpstan-import-type LetterData from QuotationLetterRules
 * @phpstan-import-type ItemData from QuotationLetterRules
 * @phpstan-import-type AreaData from QuotationLetterRules
 * @phpstan-import-type StoneData from QuotationLetterRules
 * @phpstan-import-type FeeData from QuotationLetterRules
 *
 * @phpstan-type Field array{key: string, kind: string, page: int, x: float, y: float, w: float, h: float, size: float, bold: bool, align: string}
 */
class QuotationLetterPdf
{
    private const COVER = 1;

    private const BODY = 2;

    private const TERMS = 3;

    /** Where the stones and tables start on a page, and how far down they may go. */
    private const TOP = 107.4;

    private const BOTTOM = 760.0;

    /** The price table's column edges: item, unit price, discounted price, qty., unit, total price. */
    private const COLUMNS = [111.5, 211.7, 273.5, 335.2, 377.3, 419.3, 500.8];

    /** The cost summary's column edges: area of installation, item, subtotal. */
    private const SUMMARY = [111.5, 211.7, 419.3, 500.8];

    /** A project's inspiration photo, and the stone card's photo beside it. */
    private const PROJECT_PHOTO = [111.8, 110.0, 84.4];

    private const CARD_PHOTO = [144.0, 84.4];

    /** How far down one card (or a photo with no card) takes the page. */
    private const CARD_STEP = 95.2;

    private const BLACK = [0, 0, 0];

    private const WHITE = [255, 255, 255];

    private const RED = [255, 0, 0];

    private const LIGHT = [217, 217, 217];

    private const CARD = [88, 88, 88];

    private const MARKER = [160, 160, 160];

    /**
     * The template's contact sentence, with the letter's owner's landline
     * (typed on the letter), cellular number and email (from their account).
     * Until all three are given, it says "contact us" rather than print
     * "[Landline No.]".
     */
    private const CONTACT = 'Should you have any questions or require additional clarification on any part of our proposal, please feel free to contact our landline no. %s, cellular number %s or email address %s. We look forward to our next step and thank you again for the opportunity.';

    private const CONTACT_US = 'Should you have any questions or require additional clarification on any part of our proposal, please feel free to contact us. We look forward to our next step and thank you again for the opportunity.';

    private LetterCanvas $pdf;

    /** @var array<int, string> template page => imported page */
    private array $pages = [];

    /** @var list<Field> */
    private array $fields = [];

    /** @var array<int, string|null> stone id => its thumbnail on the public disk */
    private array $stonePhotos = [];

    /** @var array<int, InquiryFile> */
    private array $projectPhotos = [];

    private bool $markers = false;

    private float $y = 0;

    /** The font size set last, in points. */
    private float $size = 12.0;

    public function __construct(private readonly StonePhoto $photos) {}

    /**
     * @param  LetterData  $data
     * @return array{pdf: string, pages: int, fields: list<Field>}
     */
    public function build(array $data, bool $markers = false): array
    {
        $this->pdf = new LetterCanvas;
        $this->fields = [];
        $this->markers = $markers;
        $this->pdf->SetTitle("Quotation letter for {$data['to_name']}", true);
        $this->pdf->SetCreator('Regray', true);

        if ($this->pdf->setSourceFile(config()->string('quotation-letters.template')) < 3) {
            throw new LogicException('The quotation letter template needs its three pages.');
        }

        foreach ([self::COVER, self::BODY, self::TERMS] as $page) {
            $this->pages[$page] = $this->pdf->importPage($page);
        }

        $this->cover($data);
        $this->body($data, QuotationLetterTotals::of($data));
        $this->terms($data);

        return ['pdf' => $this->pdf->Output('S'), 'pages' => $this->pdf->PageNo(), 'fields' => $this->fields];
    }

    /** @param LetterData $data */
    private function cover(array $data): void
    {
        $this->newPage(self::COVER);

        $rows = [
            ['to_name', 'text', $data['to_name'], '[Client Full Name]', 121.35],
            ['subject', 'text', $data['subject'], '[Subject]', 147.5],
            ['letter_date', 'date', $data['letter_date'] === '' ? '' : Carbon::parse($data['letter_date'])->format('F j, Y'), '[Date]', 173.4],
            ['location', 'text', $data['location'], '[Project Location]', 199.35],
            ['prepared_by.0', 'text', $data['prepared_by'][0] ?? null, '[Sales Assigned Name]', 225.55],
            ['prepared_by.1', 'text', $data['prepared_by'][1] ?? null, '[Technical Assigned Name]', 251.45],
        ];

        foreach ($rows as [$key, $kind, $value, $marker, $baseline]) {
            // The header fields are letter-spaced in the template (0.6 pt).
            $this->fitted(144.05, $baseline, 441.0, $value, $marker, 12.0, 0.6);
            $this->field($key, $kind, 144.05, $baseline - 11.5, 441.0, 15.0, 12.0);
        }

        $this->salutation($data);
        $this->opening($data['opening_message']);
    }

    /** @param LetterData $data */
    private function salutation(array $data): void
    {
        $x = 22.4;
        $baseline = 301.45;
        $parts = [['Dear ', false]];

        if ($data['title'] !== null) {
            $parts[] = ["{$data['title']} ", false];
        } elseif ($this->markers) {
            $parts[] = ['[Ms./Mr.] ', true];
        }

        $parts[] = $data['first_name'] !== '' ? [$data['first_name'], false] : ['[Client First Name]', $this->markers];
        $parts[] = [',', false];

        foreach ($parts as [$text, $marker]) {
            if ($text === '[Client First Name]' && ! $marker) {
                continue;
            }

            $this->font(12, false, $marker ? self::MARKER : self::BLACK);
            $this->write($x, $baseline, $text);
            $x += $this->width($text);
        }

        $this->field('salutation', 'salutation', 22.4, $baseline - 11.5, max(160.0, $x - 22.4 + 4), 15.0, 12.0);
    }

    /** The opening message, a paragraph per line, made smaller if it would run past the rule above the footer. */
    private function opening(string $message): void
    {
        $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\R+/u', $message) ?: []), fn (string $line): bool => $line !== ''));
        $marker = $paragraphs === [];

        if ($marker) {
            $paragraphs = $this->markers ? ['[Opening Message]'] : [];
        }

        $top = 316.5;
        $width = 563.4;
        $chosen = 11.0;
        $laid = [];

        foreach ([11.0, 10.5, 10.0, 9.5, 9.0, 8.5] as $size) {
            $this->font($size);
            $laid = array_map(fn (string $paragraph): array => $this->wrap($paragraph, $width), $paragraphs);
            $chosen = $size;

            if ($top + $this->height($laid, $size) <= 598.0) {
                break;
            }
        }

        $this->font($chosen, false, $marker ? self::MARKER : self::BLACK);
        $baseline = $top + $chosen * 0.905;

        foreach ($laid as $lines) {
            foreach ($lines as $line) {
                $this->write(22.4, $baseline, $line);
                $baseline += $chosen * 1.15;
            }

            $baseline += $chosen * 1.42;
        }

        $this->field('opening_message', 'multiline', 22.4, 314.5, $width, 283.5, $chosen);
    }

    /**
     * How tall paragraphs of these lines are at `$size`: 1.15 lines apart,
     * with a gap between paragraphs as the template's opening message has.
     *
     * @param  list<list<string>>  $paragraphs
     */
    private function height(array $paragraphs, float $size): float
    {
        $lines = 0;

        foreach ($paragraphs as $paragraph) {
            $lines += count($paragraph);
        }

        return $lines * $size * 1.15 + max(0, count($paragraphs) - 1) * $size * 1.42;
    }

    /** @param LetterData $data */
    private function body(array $data, QuotationLetterTotals $totals): void
    {
        $this->newPage(self::BODY);
        $this->loadPhotos($data);

        // SCOPE OF THE PROJECT, letter-spaced and underlined, as the studio's letters head it.
        $this->font(15);
        $this->pdf->letterSpacing(2.4);
        $this->write(45.1, $this->y + 14.0, 'SCOPE OF THE PROJECT');
        $this->pdf->letterSpacing(0);
        $this->pdf->SetDrawColor(...self::BLACK);
        $this->pdf->SetLineWidth(1.0);
        $this->pdf->Line(45.1, $this->y + 22.5, 262.0, $this->y + 22.5);
        $this->y += 38.0;

        foreach ($data['areas'] as $index => $area) {
            $this->project($index, $area, $totals);
        }

        $this->summary($data, $totals);
    }

    /**
     * The stones' and projects' photos the letter shows, read once: a
     * preview is written on every change in the editor.
     *
     * @param  LetterData  $data
     */
    private function loadPhotos(array $data): void
    {
        $stones = [];
        $files = [];

        foreach ($data['areas'] as $area) {
            $files[] = $area['photo_file_id'];

            foreach ($area['stones'] as $stone) {
                $stones[] = $stone['stone_id'];
            }
        }

        $stones = array_values(array_unique(array_filter($stones)));
        $files = array_values(array_unique(array_filter($files)));

        /** @var array<int, string|null> $thumbnails */
        $thumbnails = $stones === [] ? [] : Stone::query()->whereIn('id', $stones)->pluck('thumbnail_path', 'id')->all();
        $this->stonePhotos = $thumbnails;
        $this->projectPhotos = $files === [] ? [] : InquiryFile::query()->whereIn('id', $files)->get()->keyBy('id')->all();
    }

    /**
     * One project: its inspiration photo beside its first stone card (the
     * other cards under it), then its price table.
     *
     * @param  AreaData  $area
     */
    private function project(int $index, array $area, QuotationLetterTotals $totals): void
    {
        $photo = $this->projectPhoto($area);
        $framed = $photo !== null || $this->markers;
        $left = $framed ? self::PROJECT_PHOTO[0] + self::PROJECT_PHOTO[1] + 6.0 : self::PROJECT_PHOTO[0];
        $rows = max(count($area['stones']), $framed ? 1 : 0);
        $table = $this->itemRows($area);
        $heights = array_column($table, 'height');
        // The table's heading, column heads, first row and subtotal: what a card is never parted from.
        $tableStart = 15.3 + 21.7 + ($heights[0] ?? 0.0) + 19.8;
        $block = $rows * self::CARD_STEP + ($rows > 0 ? 4.0 : 0.0) + 15.3 + 21.7 + array_sum($heights) + 19.8;

        // A project that fits on a page is kept on one, as the studio's letters do.
        if ($this->y + $block > self::BOTTOM && self::TOP + $block <= self::BOTTOM) {
            $this->newPage(self::BODY);
        }

        for ($row = 0; $row < $rows; $row++) {
            $need = self::CARD_STEP + ($row === $rows - 1 ? 4.0 + $tableStart : 0.0);

            if ($this->y + $need > self::BOTTOM) {
                $this->newPage(self::BODY);
            }

            if ($row === 0 && $framed) {
                $this->photoFrame($index, $photo);
            }

            if (isset($area['stones'][$row])) {
                $this->card("areas.{$index}.stones.{$row}", $area['stones'][$row], $left);
            }

            $this->y += self::CARD_STEP;
        }

        if ($rows > 0) {
            $this->y += 4.0;
        }

        $this->area($index, $area, $totals, $table);
        $this->y += 18.0;
    }

    /**
     * Each row of a project's table: its wrapped item and remarks, and its height.
     *
     * @param  AreaData  $area
     * @return list<array{lines: list<string>, remarks: list<string>, height: float}>
     */
    private function itemRows(array $area): array
    {
        $this->font(8);
        $rows = [];

        foreach ($area['items'] as $item) {
            $description = $item['description'];
            $remarks = $item['remarks'] === null ? [] : $this->wrap("({$item['remarks']})", 92.0);
            $lines = $description === '' ? ($this->markers ? ['[Item]'] : []) : $this->wrap($description, 92.0);
            $rows[] = ['lines' => $lines, 'remarks' => $remarks, 'height' => max(31.0, (count($lines) + count($remarks)) * 10.2 + 10.8)];
        }

        return $rows;
    }

    /**
     * The project's inspiration photo as a JPEG file: one of its photos, or
     * one uploaded for the letter; null for none.
     *
     * @param  AreaData  $area
     */
    private function projectPhoto(array $area): ?string
    {
        if ($area['photo_path'] !== null) {
            return $this->photos->file($area['photo_path'], config()->string('quotation-letters.disk'), StonePhoto::PROJECT_RATIO, false);
        }

        $file = $area['photo_file_id'] === null ? null : ($this->projectPhotos[$area['photo_file_id']] ?? null);

        return $file === null ? null : $this->photos->file($file->path, $file->disk, StonePhoto::PROJECT_RATIO, false);
    }

    /** The inspiration photo, or (in the editor's preview) a grey frame to click to add one. */
    private function photoFrame(int $index, ?string $photo): void
    {
        [$x, $w, $h] = self::PROJECT_PHOTO;

        if ($photo !== null) {
            $this->pdf->Image($photo, $x, $this->y, $w, $h, 'JPG');
        } else {
            $this->placeholder($x, $this->y, $w, $h, '[PROJECT PHOTO]');
        }

        $this->field("areas.{$index}.photo", 'project-photo', $x, $this->y, $w, $h, 9.0);
    }

    private function placeholder(float $x, float $y, float $w, float $h, string $label): void
    {
        $this->pdf->SetFillColor(232, 232, 232);
        $this->pdf->SetDrawColor(180, 180, 180);
        $this->pdf->SetLineWidth(1.0);
        $this->pdf->Rect($x, $y, $w, $h, 'DF');
        $this->font(9, true, self::MARKER);
        $this->write($x + ($w - $this->width($label)) / 2, $y + $h / 2 + 3.0, $label);
    }

    /**
     * A stone card at `$left`: the stone's photo, then its name, origin,
     * size and thickness beside it.
     *
     * @param  StoneData  $stone
     */
    private function card(string $key, array $stone, float $left): void
    {
        $top = $this->y;
        [$w, $h] = self::CARD_PHOTO;
        $thumbnail = $stone['stone_id'] === null ? null : ($this->stonePhotos[$stone['stone_id']] ?? null);
        $photo = $thumbnail === null ? null : $this->photos->file($thumbnail);

        if ($photo !== null) {
            $this->pdf->Image($photo, $left, $top, $w, $h, 'JPG');
        } elseif ($this->markers) {
            $this->placeholder($left, $top, $w, $h, '[STONE PHOTO]');
        }

        $textX = $left + $w + 6.1;
        $lines = [["{$key}.name", $stone['name'], '[Stone Name]', 12.0, true, '']];

        foreach (['origin' => 'Origin', 'size' => 'Size', 'thickness' => 'Thickness'] as $field => $label) {
            if ($stone[$field] !== null || $this->markers) {
                $lines[] = ["{$key}.{$field}", $stone[$field], "[{$label}]", 9.0, false, "{$label}: "];
            }
        }

        $advance = fn (int $i): float => $i === 0 ? 14.0 : 11.4;
        $height = 10.86 + 1.9;

        foreach (array_keys(array_slice($lines, 1)) as $i) {
            $height += $advance($i);
        }

        $baseline = $top + 42.2 - $height / 2 + 10.86;

        foreach ($lines as $i => [$fieldKey, $value, $marker, $size, $bold, $label]) {
            if ($i > 0) {
                $baseline += $advance($i - 1);
            }

            $blank = $value === null || $value === '';
            $this->font($size, $bold, self::CARD);
            $this->write($textX, $baseline, $label);
            $x = $textX + $this->width($label);

            if (! $blank || $this->markers) {
                $this->font($size, $bold, $blank ? self::MARKER : self::CARD);
                $this->write($x, $baseline, $this->clip($blank ? $marker : (string) $value, 501.2 - $x));
            }

            $this->field($fieldKey, 'text', $textX, $baseline - $size * 0.92, 501.2 - $textX, $size * 1.2, $size, $bold);
        }

        $this->field("{$key}.stone_id", 'photo', $left, $top, $w, $h, 9.0);
        $this->field($key, 'stone', $left, $top, 501.2 - $left, 89.8, 9.0);
    }

    /**
     * @param  AreaData  $area
     * @param  list<array{lines: list<string>, remarks: list<string>, height: float}>  $rows  from itemRows()
     */
    private function area(int $index, array $area, QuotationLetterTotals $totals, array $rows): void
    {
        $this->font(8);
        $top = $this->y;
        $first = $rows[0]['height'] ?? 0.0;

        if ($this->y + 15.3 + 21.7 + $first + 19.8 > self::BOTTOM) {
            $this->newPage(self::BODY);
            $top = $this->y;
        }

        $this->areaHeader($index, $area['name']);

        foreach ($area['items'] as $i => $item) {
            $row = $rows[$i];
            $need = $row['height'] + ($i === count($rows) - 1 ? 19.8 : 0.0);

            if ($this->y + $need > self::BOTTOM) {
                // The table goes on over the page, under its heading again.
                $this->field("areas.{$index}", 'area', self::COLUMNS[0], $top, 389.3, $this->y - $top, 8.0);
                $this->newPage(self::BODY);
                $top = $this->y;
                $this->areaHeader($index, $area['name']);
            }

            $this->itemRow("areas.{$index}.items.{$i}", $item, $row, $totals->items[$index][$i] ?? null);
        }

        $this->totalRow("areas.{$index}.subtotal", 'Subtotal', $totals->areas[$index] ?? '0.00', 19.8, false);
        $this->field("areas.{$index}", 'area', self::COLUMNS[0], $top, 389.3, $this->y - $top, 8.0);
    }

    /** "STONE SUPPLY AND FABRICATION COST (KITCHEN)" on grey, then the column headings. */
    private function areaHeader(int $index, string $name): void
    {
        [$left, $right] = [self::COLUMNS[0], self::COLUMNS[6]];
        $this->pdf->SetFillColor(...self::LIGHT);
        $this->pdf->Rect($left, $this->y, $right - $left, 15.3, 'F');
        $this->border($left, $this->y, $right - $left, 15.3);

        $this->font(7.38, true);
        $title = 'STONE SUPPLY AND FABRICATION COST ';
        $this->write(113.5, $this->y + 10.5, $title);
        $x = 113.5 + $this->width($title);
        $blank = $name === '';
        $this->font(8, true, $blank ? self::MARKER : self::RED);
        $this->write($x, $this->y + 10.5, $this->clip($blank ? ($this->markers ? '([AREA])' : '') : '('.mb_strtoupper($name).')', $right - $x - 2));
        $this->field("areas.{$index}.name", 'text', $x, $this->y, $right - $x, 15.3, 8.0, true);
        $this->y += 15.3;

        $this->font(7.6);
        $labels = ['ITEM', 'UNIT PRICE', null, 'QTY.', 'UNIT', 'TOTAL PRICE'];

        foreach ($labels as $column => $label) {
            [$a, $b] = [self::COLUMNS[$column], self::COLUMNS[$column + 1]];
            $this->border($a, $this->y, $b - $a, 21.7);

            if ($label === null) {
                $this->centred($a, $b, $this->y + 9.0, 'DISCOUNTED');
                $this->centred($a, $b, $this->y + 18.4, 'PRICE');
            } else {
                $this->centred($a, $b, $this->y + 14.1, $label);
            }
        }

        $this->y += 21.7;
    }

    /**
     * @param  ItemData  $item
     * @param  array{lines: list<string>, remarks: list<string>, height: float}  $row
     */
    private function itemRow(string $key, array $item, array $row, ?string $total): void
    {
        $c = self::COLUMNS;
        $height = $row['height'];
        $middle = $this->y + $height / 2;

        foreach (range(0, 5) as $column) {
            $this->border($c[$column], $this->y, $c[$column + 1] - $c[$column], $height);
        }

        $count = count($row['lines']) + count($row['remarks']);
        $baseline = $middle - ($count - 1) * 10.2 / 2 + 3.3;
        $marker = $item['description'] === '';

        foreach ($row['lines'] as $line) {
            $this->font(8, false, $marker ? self::MARKER : self::BLACK);
            $this->centred($c[0], $c[1], $baseline, $line);
            $baseline += 10.2;
        }

        foreach ($row['remarks'] as $line) {
            $this->font(8, false, self::RED);
            $this->centred($c[0], $c[1], $baseline, $line);
            $baseline += 10.2;
        }

        $figure = $middle + 3.3;
        $unitPrice = $item['unit_price'] === null ? null : QuotationLetterTotals::money($item['unit_price']);
        $discounted = $item['discounted_price'] === null ? null : QuotationLetterTotals::money($item['discounted_price']);
        $this->cell($c[1], $c[2], $figure, $unitPrice, '[Unit Price]', 'R', 4.4);
        $this->cell($c[2], $c[3], $figure, $discounted, '[Disc. Price]', 'R', 4.3);
        $this->cell($c[3], $c[4], $figure, QuotationLetterTotals::quantity($item['quantity']), '[Qty]', 'C');
        $this->cell($c[4], $c[5], $figure, $item['unit'], '[Unit]', 'C');
        $this->cell($c[5], $c[6], $figure, $total === null ? null : QuotationLetterTotals::money($total), '', 'R', 1.2);

        $kinds = ['description', 'unit_price', 'discounted_price', 'quantity', 'unit', 'total'];
        $editors = ['description', 'money', 'money', 'quantity', 'text', 'total'];

        foreach ($kinds as $column => $name) {
            $this->field("{$key}.{$name}", $editors[$column], $c[$column], $this->y, $c[$column + 1] - $c[$column], $height, 8.0, false, $column === 0 || $column >= 3 && $column <= 4 ? 'C' : 'R');
        }

        $this->field($key, 'item', $c[0], $this->y, $c[6] - $c[0], $height, 8.0);
        $this->y += $height;
    }

    /**
     * COST SUMMARY: the stones' photos with their names, then a row per
     * project (its area, its main item, its subtotal), the fees with their
     * notes, and the total. Kept on one page.
     *
     * @param  LetterData  $data
     */
    private function summary(array $data, QuotationLetterTotals $totals): void
    {
        $thumbnails = $this->summaryStones($data);
        $rowHeight = 18.0;
        $need = ($thumbnails === [] ? 0.0 : 72.0) + 15.3 + 21.7 + (count($data['areas']) + count($data['fees'])) * $rowHeight + 20.0;

        if ($this->y + $need > self::BOTTOM) {
            $this->newPage(self::BODY);
        }

        if ($thumbnails !== []) {
            $this->summaryPhotos($thumbnails);
        }

        [$a, $b, $c, $d] = self::SUMMARY;
        $top = $this->y;

        $this->pdf->SetFillColor(...self::LIGHT);
        $this->pdf->Rect($a, $this->y, $d - $a, 15.3, 'F');
        $this->border($a, $this->y, $d - $a, 15.3);
        $this->font(7.38, true);
        $this->write(113.5, $this->y + 10.5, 'COST SUMMARY');
        $this->y += 15.3;

        $this->font(7.6);

        foreach ([[$a, $b, 'AREA OF INSTALLATION'], [$b, $c, 'ITEM'], [$c, $d, 'SUBTOTAL']] as [$from, $to, $label]) {
            $this->border($from, $this->y, $to - $from, 21.7);
            $this->centred($from, $to, $this->y + 14.1, $label);
        }

        $this->y += 21.7;

        foreach ($data['areas'] as $index => $area) {
            $baseline = $this->y + $rowHeight / 2 + 3.0;
            $this->border($a, $this->y, $b - $a, $rowHeight);
            $this->border($b, $this->y, $c - $b, $rowHeight);
            $this->border($c, $this->y, $d - $c, $rowHeight);

            $this->font(8, false, $area['name'] === '' ? self::MARKER : self::BLACK);
            $this->centred($a, $b, $baseline, $this->clip($area['name'] === '' ? ($this->markers ? '[Area]' : '') : $area['name'], $b - $a - 4));
            $this->font(8);
            $item = $this->clip($this->mainItem($area), $c - $b - 4);
            $this->write($c - 1.4 - $this->width($item), $baseline, $item);
            $this->font(8, true, self::RED);
            $money = QuotationLetterTotals::money($totals->areas[$index] ?? '0.00');
            $this->write($d - 1.2 - $this->width($money), $baseline, $money);
            $this->field("summary.{$index}", 'total', $a, $this->y, $d - $a, $rowHeight, 8.0, false, 'R');
            $this->y += $rowHeight;
        }

        foreach ($data['fees'] as $index => $fee) {
            $this->feeRow($index, $fee, $rowHeight);
        }

        $this->totalRow('grand_total', 'TOTAL PRICE', $totals->grandTotal, 20.0, true, self::SUMMARY[2]);
        $this->field('fees', 'fees', $a, $top, $d - $a, $this->y - $top, 8.0);
    }

    /**
     * The stones of every project with a photo, each once, at most five: the
     * row of pictures over the cost summary.
     *
     * @param  LetterData  $data
     * @return list<array{photo: string, name: string}>
     */
    private function summaryStones(array $data): array
    {
        $seen = [];
        $shown = [];

        foreach ($data['areas'] as $area) {
            foreach ($area['stones'] as $stone) {
                $thumbnail = $stone['stone_id'] === null ? null : ($this->stonePhotos[$stone['stone_id']] ?? null);

                if ($thumbnail === null || isset($seen[$stone['stone_id']]) || count($shown) === 5) {
                    continue;
                }

                $photo = $this->photos->file($thumbnail);
                $seen[$stone['stone_id']] = true;

                if ($photo !== null) {
                    $shown[] = ['photo' => $photo, 'name' => $stone['name']];
                }
            }
        }

        return $shown;
    }

    /** @param list<array{photo: string, name: string}> $stones */
    private function summaryPhotos(array $stones): void
    {
        [$w, $h] = [86.0, 86.0 / StonePhoto::RATIO];
        $span = self::SUMMARY[3] - self::SUMMARY[0];
        $gap = ($span - count($stones) * $w) / (count($stones) + 1);

        foreach ($stones as $i => $stone) {
            $x = self::SUMMARY[0] + $gap + $i * ($w + $gap);
            $this->pdf->Image($stone['photo'], $x, $this->y, $w, $h, 'JPG');
            $this->font(8.5, true, self::CARD);
            $this->centred($x - $gap / 2, $x + $w + $gap / 2, $this->y + $h + 10.5, $this->clip($stone['name'], $w + $gap - 4));
        }

        $this->y += 72.0;
    }

    /**
     * What a project's summary row names: its first stone, else its first row.
     *
     * @param  AreaData  $area
     */
    private function mainItem(array $area): string
    {
        foreach ($area['items'] as $item) {
            if ($item['kind'] === 'stone' && $item['description'] !== '') {
                return $item['description'];
            }
        }

        return $area['items'][0]['description'] ?? '';
    }

    /**
     * A fee: its label and (in red, in brackets) its note across the first
     * two columns, then its amount, or its word in red brackets.
     *
     * @param  FeeData  $fee
     */
    private function feeRow(int $index, array $fee, float $height): void
    {
        [$a, , $c, $d] = self::SUMMARY;
        $this->border($a, $this->y, $c - $a, $height);
        $this->border($c, $this->y, $d - $c, $height);
        $baseline = $this->y + $height / 2 + 3.0;
        $right = $c - 1.4;

        $note = $fee['note'] === null ? ($this->markers ? '[Note]' : null) : "({$fee['note']})";

        if ($note !== null) {
            $this->font(8, true, $fee['note'] === null ? self::MARKER : self::RED);
            $note = $this->clip($note, 150.0);
            $width = $this->width($note);
            $this->write($right - $width, $baseline, $note);
            $this->field("fees.{$index}.note", 'text', $right - max($width, 40.0), $this->y, max($width, 40.0), $height, 8.0, true, 'R');
            $right -= $width + 3.0;
        }

        $this->font(8, false, $fee['label'] === '' ? self::MARKER : self::BLACK);
        $label = $this->clip($fee['label'] === '' ? '[Fee]' : $fee['label'], $right - $a - 4);
        $this->write($right - $this->width($label), $baseline, $label);
        $this->field("fees.{$index}.label", 'text', $a, $this->y, $right - $a, $height, 8.0, false, 'R');

        if ($fee['text'] !== null) {
            $this->font(8, true, self::RED);
            $value = $this->clip("({$fee['text']})", $d - $c - 2.4);
            $this->write($d - 1.2 - $this->width($value), $baseline, $value);
        } else {
            $this->font(8, true, self::RED);
            $this->cell($c, $d, $baseline, $fee['amount'] === null ? null : QuotationLetterTotals::money($fee['amount']), '[Amount]', 'R', 1.2);
        }

        $this->field("fees.{$index}.amount", 'fee', $c, $this->y, $d - $c, $height, 8.0, true, 'R');
        $this->field("fees.{$index}", 'fee-row', $a, $this->y, $d - $a, $height, 8.0);
        $this->y += $height;
    }

    /** A red row: an area's subtotal, or the total, split where its amount starts. */
    private function totalRow(string $key, string $label, string $amount, float $height, bool $bold, float $split = self::COLUMNS[5]): void
    {
        [$left, $right] = [self::COLUMNS[0], self::COLUMNS[6]];
        $this->pdf->SetFillColor(...self::RED);
        $this->pdf->Rect($left, $this->y, $right - $left, $height, 'F');
        $this->border($left, $this->y, $split - $left, $height);
        $this->border($split, $this->y, $right - $split, $height);

        $baseline = $this->y + $height / 2 + 3.4;
        $this->font(8, $bold, self::WHITE);
        $this->write($split - 1.2 - $this->width($label), $baseline, $label);
        $money = QuotationLetterTotals::money($amount);
        $this->write($right - 1.2 - $this->width($money), $baseline, $money);
        $this->field($key, 'total', $split, $this->y, $right - $split, $height, 8.0, $bold, 'R');
        $this->y += $height;
    }

    /** @param LetterData $data */
    private function terms(array $data): void
    {
        $this->newPage(self::TERMS);

        $this->font(10);
        // MultiCell starts each line after the first at the left margin.
        $this->pdf->SetLeftMargin(45.1);
        $this->pdf->SetXY(45.1, 578.4);
        $owner = $data['owner'];
        $this->pdf->MultiCell(524.8, 12.65, self::encode(self::contactSentence($data['owner_landline'], $owner['cellular'] ?? null, $owner['email'] ?? null)), 0, 'J');
        $this->pdf->SetLeftMargin(0);

        // The owner signs under BEST REGARDS, level with the client under CONFORME.
        $this->fitted(45.1, 728.1, 250.0, $owner === null ? null : mb_strtoupper($owner['name']), '[OWNER NAME]', 11.0, 0.0);
        $this->field('owner', 'owner', 45.1, 716.5, 250.0, 15.0, 11.0);

        $this->font(11);
        $this->write(306.1, 728.1, $this->clip(mb_strtoupper($data['to_name']), 263.0));
        $this->field('to_name', 'conforme', 306.1, 716.5, 263.8, 15.0, 11.0);
    }

    /** The full contact sentence with all three details, else the short one. */
    public static function contactSentence(?string $landline, ?string $cellular, ?string $email): string
    {
        return filled($landline) && filled($cellular) && filled($email)
            ? sprintf(self::CONTACT, $landline, $cellular, $email)
            : self::CONTACT_US;
    }

    private function newPage(int $template): void
    {
        $this->pdf->AddPage();
        $this->pdf->useTemplate($this->pages[$template]);
        $this->y = self::TOP;
    }

    /** One line of `$value` (or its marker), made smaller down to 8 pt, then cut, to fit `$width`. */
    private function fitted(float $x, float $baseline, float $width, ?string $value, string $marker, float $size, float $spacing): void
    {
        $blank = $value === null || $value === '';

        if ($blank && ! $this->markers) {
            return;
        }

        $text = $blank ? $marker : $value;
        $gaps = max(0, mb_strlen($text) - 1);
        $points = $size;

        while (true) {
            $this->font($points, false, $blank ? self::MARKER : self::BLACK);

            if ($points <= 8.0 || $this->width($text) + $spacing * $points / $size * $gaps <= $width) {
                break;
            }

            $points -= 0.5;
        }

        $this->pdf->letterSpacing($spacing * $points / $size);
        $this->write($x, $baseline, $this->clip($text, $width - $spacing * $gaps));
        $this->pdf->letterSpacing(0);
    }

    /** A value in the column from `$a` to `$b`, or its grey marker in the editor's preview. */
    private function cell(float $a, float $b, float $baseline, ?string $value, string $marker, string $align, float $pad = 0.0): void
    {
        $blank = $value === null || $value === '';

        if ($blank && (! $this->markers || $marker === '')) {
            return;
        }

        $this->font($this->size, false, $blank ? self::MARKER : self::BLACK);
        $text = $this->clip($blank ? $marker : (string) $value, $b - $a - 2 * max($pad, 1.0));

        match ($align) {
            'C' => $this->centred($a, $b, $baseline, $text),
            default => $this->write($b - $pad - $this->width($text), $baseline, $text),
        };
    }

    private function centred(float $a, float $b, float $baseline, string $text): void
    {
        $this->write($a + ($b - $a - $this->width($text)) / 2, $baseline, $text);
    }

    private function border(float $x, float $y, float $w, float $h): void
    {
        $this->pdf->SetDrawColor(...self::BLACK);
        $this->pdf->SetLineWidth(0.75);
        $this->pdf->Rect($x, $y, $w, $h, 'D');
    }

    /** @param array{int, int, int} $color */
    private function font(float $size, bool $bold = false, array $color = self::BLACK): void
    {
        $this->size = $size;
        $this->pdf->SetFont('Helvetica', $bold ? 'B' : '', $size);
        $this->pdf->SetTextColor(...$color);
    }

    private function write(float $x, float $baseline, string $text): void
    {
        if ($text !== '') {
            $this->pdf->Text($x, $baseline, self::encode($text));
        }
    }

    private function width(string $text): float
    {
        return $this->pdf->GetStringWidth(self::encode($text));
    }

    /** `$text` cut with an ellipsis to fit `$width` in the current font. */
    private function clip(string $text, float $width): string
    {
        if ($this->width($text) <= $width) {
            return $text;
        }

        while ($text !== '' && $this->width($text.'…') > $width) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).'…';
    }

    /**
     * `$text` broken into lines no wider than `$width` in the current font,
     * at spaces where it can, inside a word where one is too long.
     *
     * @return list<string>
     */
    private function wrap(string $text, float $width): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";

            if ($this->width($candidate) <= $width) {
                $line = $candidate;

                continue;
            }

            if ($line !== '') {
                $lines[] = $line;
            }

            while ($this->width($word) > $width && mb_strlen($word) > 1) {
                $cut = mb_strlen($word) - 1;

                while ($cut > 1 && $this->width(mb_substr($word, 0, $cut)) > $width) {
                    $cut--;
                }

                $lines[] = mb_substr($word, 0, $cut);
                $word = mb_substr($word, $cut);
            }

            $line = $word;
        }

        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    private function field(string $key, string $kind, float $x, float $y, float $w, float $h, float $size, bool $bold = false, string $align = 'L'): void
    {
        $this->fields[] = [
            'key' => $key,
            'kind' => $kind,
            'page' => $this->pdf->PageNo() - 1,
            'x' => round($x, 2),
            'y' => round($y, 2),
            'w' => round($w, 2),
            'h' => round($h, 2),
            'size' => round($size, 2),
            'bold' => $bold,
            'align' => $align,
        ];
    }

    /**
     * Text as FPDF's built-in fonts take it (Windows-1252): letters with
     * accents, ñ, “quotes”, – and … stay; anything else becomes "?". Control
     * characters become spaces.
     */
    private static function encode(string $text): string
    {
        return (string) mb_convert_encoding((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text), 'Windows-1252', 'UTF-8');
    }
}
