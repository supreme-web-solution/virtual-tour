<?php

namespace App\Services\Agency;

use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Reads rows from a CSV or Excel (.xlsx, .xlsm) file and writes small Excel
 * files, with no extra packages. Only the first sheet is read, and only cell
 * values (formulas give the value Excel last stored).
 */
class SpreadsheetFile
{
    /**
     * @return iterable<int, list<string>>
     */
    public function rows(string $path, string $extension): iterable
    {
        return in_array(strtolower($extension), ['xlsx', 'xlsm'], true)
            ? $this->excelRows($path)
            : $this->csvRows($path);
    }

    /**
     * @return iterable<int, list<string>>
     */
    protected function csvRows(string $path): iterable
    {
        $handle = fopen($path, 'r');
        abort_if($handle === false, 422, __('The file could not be read.'));

        try {
            while (($row = fgetcsv($handle, escape: '\\')) !== false) {
                yield array_map(fn ($value) => (string) $value, $row);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return iterable<int, list<string>>
     */
    protected function excelRows(string $path): iterable
    {
        $zip = new ZipArchive;
        abort_unless($zip->open($path) === true, 422, __('The Excel file could not be read. Save it as .xlsx or CSV and try again.'));

        try {
            $shared = $this->sharedStrings($zip);
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');

            if ($sheet === false) {
                foreach (range(0, $zip->numFiles - 1) as $index) {
                    $name = (string) $zip->getNameIndex($index);

                    if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name) === 1) {
                        $sheet = $zip->getFromIndex($index);

                        break;
                    }
                }
            }

            abort_if($sheet === false || $sheet === '', 422, __('The Excel file has no sheet to read.'));

            $xml = new SimpleXMLElement($sheet, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } catch (Throwable) {
            $zip->close();
            abort(422, __('The Excel file could not be read. Save it as .xlsx or CSV and try again.'));
        }

        $zip->close();

        foreach ($xml->sheetData->row ?? [] as $row) {
            $cells = [];

            foreach ($row->c as $cell) {
                $cells[$this->columnIndex((string) $cell['r'])] = $this->cellValue($cell, $shared);
            }

            if ($cells === []) {
                yield [];

                continue;
            }

            $line = array_fill(0, max(array_keys($cells)) + 1, '');

            foreach ($cells as $index => $value) {
                $line[$index] = $value;
            }

            yield array_values($line);
        }
    }

    /**
     * @return list<string>
     */
    protected function sharedStrings(ZipArchive $zip): array
    {
        $content = $zip->getFromName('xl/sharedStrings.xml');

        if ($content === false) {
            return [];
        }

        $xml = new SimpleXMLElement($content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $strings = [];

        foreach ($xml->si as $item) {
            $strings[] = $this->richText($item);
        }

        return $strings;
    }

    protected function richText(SimpleXMLElement $item): string
    {
        if (isset($item->t)) {
            return (string) $item->t;
        }

        $text = '';

        foreach ($item->r ?? [] as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /**
     * @param  list<string>  $shared
     */
    protected function cellValue(SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) $cell['t'];

        return match ($type) {
            's' => $shared[(int) $cell->v] ?? '',
            'inlineStr' => $this->richText($cell->is),
            'b' => (string) $cell->v === '1' ? 'TRUE' : 'FALSE',
            default => trim((string) $cell->v),
        };
    }

    protected function columnIndex(string $reference): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($reference)) ?: 'A';
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /**
     * A one-sheet .xlsx file made from rows of text.
     *
     * @param  list<list<string>>  $rows
     */
    public function writeExcel(array $rows, string $sheetName = 'Prospects'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE | ZipArchive::CREATE);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.htmlspecialchars($sheetName, ENT_XML1).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>');

        $body = '';

        foreach ($rows as $rowIndex => $row) {
            $body .= '<row r="'.($rowIndex + 1).'">';

            foreach ($row as $columnIndex => $value) {
                $reference = $this->columnName($columnIndex).($rowIndex + 1);
                $style = $rowIndex === 0 ? ' s="1"' : '';
                $body .= '<c r="'.$reference.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.htmlspecialchars($value, ENT_XML1).'</t></is></c>';
            }

            $body .= '</row>';
        }

        $columns = '<cols><col min="1" max="'.max(1, count($rows[0] ?? [])).'" width="22" customWidth="1"/></cols>';
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$columns.'<sheetData>'.$body.'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    protected function columnName(int $index): string
    {
        $name = '';
        $number = $index + 1;

        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder).$name;
            $number = intdiv($number - 1, 26);
        }

        return $name;
    }
}
