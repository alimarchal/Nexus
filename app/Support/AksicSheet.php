<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * The cell values of one .xlsx sheet, read as a stream.
 *
 * PhpSpreadsheet loads the whole sheet as objects (about 190 MB for 1,800 rows), which does not fit on a small
 * hosting account. This reads the sheet XML row by row and keeps only the values (a few MB). Values are the raw
 * stored ones, like PhpSpreadsheet's "read data only" mode: dates stay Excel serial numbers.
 */
final class AksicSheet
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @param  array<int, array<int, mixed>>  $rows  row => [column index => value]
     */
    private function __construct(private readonly array $rows, private readonly int $highestRow) {}

    public static function open(string $path, string $preferredSheet = 'AKSIC Import'): self
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('The file is not a readable .xlsx workbook.');
        }

        try {
            $sheetFile = self::sheetFile($zip, $preferredSheet);
            $strings = self::sharedStrings($path, $zip);
        } finally {
            $zip->close();
        }

        return self::readSheet($path, $sheetFile, $strings);
    }

    public function getHighestDataRow(): int
    {
        return $this->highestRow;
    }

    public function value(int $columnIndex, int $row): mixed
    {
        return $this->rows[$row][$columnIndex] ?? null;
    }

    private static function sheetFile(ZipArchive $zip, string $preferredSheet): string
    {
        $workbook = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $relations = simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));

        if ($workbook === false || $relations === false) {
            throw new RuntimeException('The workbook has no sheets.');
        }

        $workbook->registerXPathNamespace('m', self::MAIN);
        $sheets = [];

        foreach ($workbook->xpath('//m:sheets/m:sheet') ?: [] as $sheet) {
            $sheets[(string) $sheet['name']] = (string) $sheet->attributes(self::REL)['id'];
        }

        $relationId = $sheets[$preferredSheet] ?? (array_values($sheets)[0] ?? null);
        $target = null;

        foreach ($relations->Relationship as $relation) {
            if ((string) $relation['Id'] === $relationId) {
                $target = (string) $relation['Target'];
            }
        }

        if ($target === null) {
            throw new RuntimeException('The workbook has no sheets.');
        }

        $target = ltrim($target, '/');

        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
    }

    /**
     * @return array<int, string>
     */
    private static function sharedStrings(string $path, ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $reader = new XMLReader;
        $reader->open('zip://'.$path.'#xl/sharedStrings.xml');
        $strings = [];

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $item = simplexml_load_string($reader->readOuterXml());
                $text = '';

                if ($item !== false) {
                    if (isset($item->t)) {
                        $text = (string) $item->t;
                    } else {
                        foreach ($item->r as $run) {
                            $text .= (string) $run->t;
                        }
                    }
                }

                $strings[] = $text;
            }
        }

        $reader->close();

        return $strings;
    }

    /**
     * @param  array<int, string>  $strings
     */
    private static function readSheet(string $path, string $sheetFile, array $strings): self
    {
        $reader = new XMLReader;
        $reader->open('zip://'.$path.'#'.$sheetFile);

        $rows = [];
        $highest = 0;
        $coordinate = null;
        $type = 'n';
        $value = null;
        $inline = '';
        $inInline = false;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                switch ($reader->localName) {
                    case 'c':
                        $coordinate = $reader->getAttribute('r');
                        $type = $reader->getAttribute('t') ?? 'n';
                        $value = null;
                        $inline = '';
                        break;
                    case 'v':
                        $value = $reader->readString();
                        break;
                    case 'is':
                        $inInline = true;
                        break;
                    case 't':
                        if ($inInline) {
                            $inline .= $reader->readString();
                        }
                        break;
                }

                continue;
            }

            if ($reader->nodeType !== XMLReader::END_ELEMENT) {
                continue;
            }

            if ($reader->localName === 'is') {
                $inInline = false;
            }

            if ($reader->localName !== 'c' || $coordinate === null) {
                continue;
            }

            $cell = self::cellValue($type, $value, $inline, $strings);
            [$column, $row] = Coordinate::coordinateFromString($coordinate);

            if ($cell !== null && $cell !== '') {
                $rows[$row][Coordinate::columnIndexFromString($column)] = $cell;
                $highest = max($highest, $row);
            }

            $coordinate = null;
        }

        $reader->close();

        return new self($rows, $highest);
    }

    /**
     * @param  array<int, string>  $strings
     */
    private static function cellValue(string $type, ?string $value, string $inline, array $strings): mixed
    {
        return match ($type) {
            'inlineStr' => $inline,
            's' => $value === null ? null : ($strings[(int) $value] ?? null),
            'b' => $value === null ? null : $value === '1',
            'str', 'e', 'd' => $value,
            default => self::number($value),
        };
    }

    private static function number(?string $value): int|float|null
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $number == (int) $number && abs($number) < 1e15 ? (int) $number : $number;
    }
}
