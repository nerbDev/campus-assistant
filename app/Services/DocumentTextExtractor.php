<?php

namespace App\Services;

use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;

class DocumentTextExtractor
{
    /**
     * Extract raw text from a file on disk, based on its extension.
     */
    public function extract(string $absolutePath): string
    {
        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => $this->extractFromPdf($absolutePath),
            'docx' => $this->extractFromDocx($absolutePath),
            default => throw new RuntimeException("Unsupported file type: .{$extension}"),
        };
    }

    protected function extractFromPdf(string $absolutePath): string
    {
        $parser = new PdfParser();
        $pdf = $parser->parseFile($absolutePath);

        return $pdf->getText();
    }

    protected function extractFromDocx(string $absolutePath): string
    {
        $phpWord = WordIOFactory::load($absolutePath);
        $text = '';

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $text .= $this->extractElementText($element) . "\n";
            }
        }

        return $text;
    }

    /**
     * PHPWord elements are a mixed bag (TextRun, Text, Table, ListItem, etc.).
     * This pulls readable text out of the common ones.
     */
    protected function extractElementText($element): string
    {
        if (method_exists($element, 'getText')) {
            return $element->getText();
        }

        if (method_exists($element, 'getElements')) {
            $text = '';
            foreach ($element->getElements() as $child) {
                $text .= $this->extractElementText($child) . ' ';
            }
            return $text;
        }

        if (method_exists($element, 'getRows')) {
            // Table
            $text = '';
            foreach ($element->getRows() as $row) {
                foreach ($row->getCells() as $cell) {
                    foreach ($cell->getElements() as $cellElement) {
                        $text .= $this->extractElementText($cellElement) . ' ';
                    }
                }
                $text .= "\n";
            }
            return $text;
        }

        return '';
    }
}
