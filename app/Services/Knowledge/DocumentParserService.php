<?php

namespace App\Services\Knowledge;

use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use Smalot\PdfParser\Parser as PdfParser;

class DocumentParserService
{
    public function extractText(string $absolutePath, string $extension): string
    {
        $ext = strtolower(ltrim($extension, '.'));

        return match ($ext) {
            'csv' => $this->parseCsv($absolutePath),
            'pdf' => $this->parsePdf($absolutePath),
            'docx', 'doc' => $this->parseWord($absolutePath),
            'txt', 'md' => trim((string) file_get_contents($absolutePath)),
            default => throw new \RuntimeException("Unsupported file type: .{$ext}"),
        };
    }

    private function parseCsv(string $path): string
    {
        $handle = fopen($path, 'rb');
        if (! $handle) {
            throw new \RuntimeException('Unable to read CSV file.');
        }

        $lines = [];
        $headers = null;
        $rowIndex = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $rowIndex++;
            if ($rowIndex === 1) {
                $headers = array_map(fn ($h) => trim((string) $h), $row);

                continue;
            }

            $pairs = [];
            foreach ($row as $i => $value) {
                $key = $headers[$i] ?? "col_{$i}";
                $val = trim((string) $value);
                if ($val !== '') {
                    $pairs[] = "{$key}: {$val}";
                }
            }

            if ($pairs !== []) {
                $lines[] = 'Record '.($rowIndex - 1).': '.implode(' | ', $pairs);
            }
        }

        fclose($handle);

        return implode("\n", $lines);
    }

    private function parsePdf(string $path): string
    {
        $parser = new PdfParser;
        $pdf = $parser->parseFile($path);

        return trim($pdf->getText());
    }

    private function parseWord(string $path): string
    {
        $phpWord = WordIOFactory::load($path);
        $chunks = [];

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $text = $this->extractWordElementText($element);
                if ($text !== '') {
                    $chunks[] = $text;
                }
            }
        }

        return trim(implode("\n", $chunks));
    }

    private function extractWordElementText(object $element): string
    {
        if (method_exists($element, 'getText')) {
            $text = $element->getText();

            return is_string($text) ? trim($text) : '';
        }

        if (method_exists($element, 'getElements')) {
            $parts = [];
            foreach ($element->getElements() as $child) {
                $t = $this->extractWordElementText($child);
                if ($t !== '') {
                    $parts[] = $t;
                }
            }

            return implode(' ', $parts);
        }

        if (method_exists($element, 'getRows')) {
            $rows = [];
            foreach ($element->getRows() as $row) {
                $cells = [];
                foreach ($row->getCells() as $cell) {
                    $cellText = $this->extractWordElementText($cell);
                    if ($cellText !== '') {
                        $cells[] = $cellText;
                    }
                }
                if ($cells !== []) {
                    $rows[] = implode(' | ', $cells);
                }
            }

            return implode("\n", $rows);
        }

        return '';
    }
}
