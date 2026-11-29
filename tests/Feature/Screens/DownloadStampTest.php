<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Parser;
use Tests\Support\Journey;

/*
 * Name and date on downloads (decided 29 Nov 2026): the PDFs and workbooks the platform makes
 * carry who downloaded them and when, on every page, which discourages careless sharing.
 * Files people uploaded are left exactly as they are.
 */

beforeEach(function () {
    Notification::fake();
    $this->j = Journey::begin();
    $this->ngs = User::factory()->generalSecretary($this->j->zambia)->create(['name' => 'Mwila Banda']);
    $this->assessment = $this->j->assessmentAt('closed');
    // 29 Nov 2026, 11:05 in Nairobi (08:05 UTC).
    $this->travelTo(now()->setDate(2026, 11, 29)->setTime(8, 5));
    $this->stamp = 'Downloaded by Mwila Banda on 29 Nov 2026, 11:05 (Nairobi time)';
});

it('stamps every page of a dashboard PDF, and its properties, with who downloaded it and when', function () {
    $content = $this->actingAs($this->ngs)->get(route('movements.report', [$this->j->zambia, 'pdf']))->assertOk()->getContent();
    $document = (new Parser)->parseContent($content);

    foreach ($document->getPages() as $page) {
        expect($page->getText())->toContain($this->stamp);
    }
    expect($document->getDetails()['Subject'] ?? null)->toBe($this->stamp);

    // AAYMCA's own dashboard too, with its downloader's name.
    $region = (new Parser)->parseContent($this->actingAs($this->j->otherStaff)->get(route('dashboard.report', ['format' => 'pdf']))->getContent());
    expect($region->getText())->toContain('Downloaded by '.$this->j->otherStaff->name.' on 29 Nov 2026, 11:05');
});

it('stamps a dashboard workbook under its figures, in every sheet’s printed footer and in its properties', function () {
    $content = $this->actingAs($this->ngs)->get(route('movements.report', [$this->j->zambia, 'xlsx']))->assertOk()->getContent();
    $path = tempnam(sys_get_temp_dir(), 'wb').'.xlsx';
    file_put_contents($path, $content);
    $book = IOFactory::load($path);

    $first = $book->getSheet(0);
    expect((string) $first->getCell('A'.$first->getHighestRow())->getValue())->toBe($this->stamp)
        ->and($book->getProperties()->getDescription())->toBe($this->stamp);
    foreach ($book->getAllSheets() as $sheet) {
        expect($sheet->getHeaderFooter()->getOddFooter())->toContain($this->stamp)->toContain('Page &P of &N');
    }
    // The tables themselves are untouched: headings in the first row, for sorting and filtering.
    expect($first->getCell('A1')->getValue())->toBe('Figure');
    $book->disconnectWorksheets();
    @unlink($path);
});

it('leaves the files people uploaded exactly as they were', function () {
    $form = $this->j->form($this->assessment)->currentUpload()->firstOrFail();
    $response = $this->actingAs($this->ngs)->get(route('downloads.form', ['formUpload' => $form, 'original' => 1]))->assertOk();

    expect(hash('sha256', $response->streamedContent()))->toBe($form->sha256);
});
