<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PharData;
use SimpleXMLElement;

class SpreadsheetReader
{
    private const MAX_ROWS = 1001;

    public function read(UploadedFile $file): array
    {
        return match (strtolower($file->getClientOriginalExtension())) {
            'csv' => $this->readCsv($file),
            'xlsx' => $this->readXlsx($file),
            default => throw ValidationException::withMessages([
                'file' => 'Upload file .xlsx atau .csv.',
            ]),
        };
    }

    private function readCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');

        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'File tidak dapat dibaca.']);
        }

        try {
            $rows = [];

            while (($row = fgetcsv($handle)) !== false) {
                $rows[] = $row;

                if (count($rows) > self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => 'Maksimal 1.000 baris data per import.']);
                }
            }
        } finally {
            fclose($handle);
        }

        return $this->withHeaders($rows);
    }

    private function readXlsx(UploadedFile $file): array
    {
        try {
            $archive = new PharData($file->getRealPath());
        } catch (\PharException|\UnexpectedValueException $exception) {
            throw ValidationException::withMessages(['file' => 'File XLSX tidak valid.']);
        }

        $workbook = $this->xml($this->archiveContent($archive, 'xl/workbook.xml'));
        $relationships = $this->xml($this->archiveContent($archive, 'xl/_rels/workbook.xml.rels'));
        $workbook->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $relationships->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $sheets = $workbook->xpath('/x:workbook/x:sheets/x:sheet');
        $links = $relationships->xpath('/r:Relationships/r:Relationship');
        $sheet = $sheets[0] ?? null;

        if ($sheet === null) {
            throw ValidationException::withMessages(['file' => 'Workbook tidak memiliki worksheet.']);
        }

        $sheetRelations = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationshipId = (string) ($sheetRelations['id'] ?? '');
        $target = null;

        foreach ($links as $link) {
            if ((string) $link['Id'] === $relationshipId) {
                $target = (string) $link['Target'];
                break;
            }
        }

        if ($target === null || str_contains($target, '..')) {
            throw ValidationException::withMessages(['file' => 'Worksheet pertama tidak dapat dibaca.']);
        }

        $sheetPath = ltrim($target, '/');
        $sheetPath = str_starts_with($sheetPath, 'xl/') ? $sheetPath : 'xl/'.$sheetPath;
        $sheetXml = $this->xml($this->archiveContent($archive, $sheetPath));
        $sheetXml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $sharedStrings = $this->readSharedStrings($archive);
        $rowNodes = $sheetXml->xpath('/x:worksheet/x:sheetData/x:row') ?: [];

        if (count($rowNodes) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Maksimal 1.000 baris data per import.']);
        }

        $rows = [];

        foreach ($rowNodes as $rowNode) {
            $rowNode->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $cells = $rowNode->xpath('./x:c') ?: [];
            $row = [];

            foreach ($cells as $cell) {
                $cell->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $column = $this->columnIndex((string) $cell['r']);
                $type = (string) $cell['t'];
                $valueNodes = $cell->xpath('./x:v') ?: [];
                $value = isset($valueNodes[0]) ? (string) $valueNodes[0] : '';

                if ($type === 's') {
                    $value = $sharedStrings[(int) $value] ?? '';
                } elseif ($type === 'inlineStr') {
                    $textNodes = $cell->xpath('.//x:is//x:t') ?: [];
                    $value = implode('', array_map(static fn (SimpleXMLElement $text): string => (string) $text, $textNodes));
                }

                $row[$column] = $value;
            }

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        return $this->withHeaders($rows);
    }

    private function readSharedStrings(PharData $archive): array
    {
        if (! $archive->offsetExists('xl/sharedStrings.xml')) {
            return [];
        }

        $xml = $this->xml($this->archiveContent($archive, 'xl/sharedStrings.xml'));
        $xml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $strings = [];

        foreach ($xml->xpath('/x:sst/x:si') ?: [] as $item) {
            $item->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $textNodes = $item->xpath('.//x:t') ?: [];
            $strings[] = implode('', array_map(static fn (SimpleXMLElement $text): string => (string) $text, $textNodes));
        }

        return $strings;
    }

    private function withHeaders(array $rows): array
    {
        $headers = array_shift($rows);

        if (! is_array($headers) || $headers === []) {
            throw ValidationException::withMessages(['file' => 'Baris pertama harus berisi nama kolom.']);
        }

        $headers = array_map(fn ($header): string => $this->normalizeHeader((string) $header), $headers);

        return array_values(array_filter(array_map(function (array $row) use ($headers): array {
            $values = [];

            foreach ($headers as $index => $header) {
                if ($header !== '') {
                    $values[$header] = trim((string) ($row[$index] ?? ''));
                }
            }

            return $values;
        }, $rows), static fn (array $row): bool => count(array_filter($row, static fn (string $value): bool => $value !== '')) > 0));
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', trim($header)) ?? '';

        return strtolower(preg_replace('/[^a-z0-9]+/i', '_', $header) ?? '');
    }

    private function columnIndex(string $reference): int
    {
        preg_match('/^[A-Z]+/i', $reference, $matches);
        $index = 0;

        foreach (str_split(strtoupper($matches[0] ?? 'A')) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }

    private function archiveContent(PharData $archive, string $path): string
    {
        if (! $archive->offsetExists($path)) {
            throw ValidationException::withMessages(['file' => 'File XLSX tidak memiliki bagian yang diperlukan.']);
        }

        return $archive[$path]->getContent();
    }

    private function xml(string $content): SimpleXMLElement
    {
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

        if ($xml === false) {
            throw ValidationException::withMessages(['file' => 'Struktur XML pada workbook tidak valid.']);
        }

        return $xml;
    }
}
