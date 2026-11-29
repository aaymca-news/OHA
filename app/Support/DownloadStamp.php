<?php

namespace App\Support;

use App\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Who downloaded a file the platform makes, and when (decided 29 Nov 2026): "Downloaded by
 * Gloria Anyika on 29 Nov 2026, 14:05 (Nairobi time)", on every page of its PDFs and in its
 * Excel workbooks, which discourages careless sharing. Files people uploaded (the OHA Form,
 * reports, ODPs, evidence) are never changed: the download log records who took those.
 */
final class DownloadStamp
{
    public static function text(User $user): string
    {
        return 'Downloaded by '.$user->name.' on '.now((string) config('oha.timezone'))->format(DateFormats::STAMP).' (Nairobi time)';
    }

    /**
     * Stamps a workbook: a line under the first sheet's figures, every sheet's printed
     * footer, and the file's own properties. Its tables are left as they are, for sorting
     * and filtering.
     */
    public static function onWorkbook(Spreadsheet $book, string $stamp): void
    {
        $book->getProperties()->setDescription($stamp)->setLastModifiedBy($stamp);

        foreach ($book->getAllSheets() as $sheet) {
            $sheet->getHeaderFooter()
                ->setOddFooter('&L&8'.self::footerText($stamp).'&R&8Page &P of &N')
                ->setEvenFooter('&L&8'.self::footerText($stamp).'&R&8Page &P of &N');
        }

        $first = $book->getSheet(0);
        $row = $first->getHighestDataRow() + 2;
        $first->setCellValue('A'.$row, $stamp);
        $first->getStyle('A'.$row)->getFont()->setItalic(true)->getColor()->setRGB('6B6862');
    }

    /** In a printed footer "&" starts a code: written as "&&". */
    private static function footerText(string $stamp): string
    {
        return str_replace('&', '&&', $stamp);
    }
}
