<?php

namespace App\Services;

use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\IOFactory;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

class ResumeTextExtractor
{
    public function extract(string $path, string $extension): string
    {
        try {
            $text = match ($extension) {
                'pdf' => (new Parser)->parseFile($path)->getText(),
                'docx' => $this->docx($path),
                'txt' => file_get_contents($path),
            };
        } catch (ResumeImportException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new ResumeImportException('The resume could not be read. Check that the file opens and is not password protected.');
        }

        if (! is_string($text) || ! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw new ResumeImportException('The resume does not contain valid UTF-8 text.');
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", preg_replace('/^\x{FEFF}/u', '', $text)));
        if ($text === '') {
            throw new ResumeImportException('No selectable text was found. Upload a text-based PDF, DOCX, or TXT file.');
        }
        if (mb_strlen($text) > 60000) {
            throw new ResumeImportException('The resume text is too long to import. Upload a file with up to 60,000 characters.');
        }

        return $text;
    }

    private function docx(string $path): string
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw new ResumeImportException('The file is not a readable DOCX document.');
        }

        try {
            if ($archive->numFiles > 1000 || $archive->locateName('word/document.xml') === false) {
                throw new ResumeImportException('The file is not a supported DOCX document.');
            }

            $expandedSize = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $expandedSize += $archive->statIndex($index)['size'];
                if ($expandedSize > 20 * 1024 * 1024) {
                    throw new ResumeImportException('The DOCX is too large after decompression.');
                }
            }
        } finally {
            $archive->close();
        }

        $reader = IOFactory::createReader('Word2007');
        $reader->setImageLoading(false);
        $sections = $reader->load($path)->getSections();

        return implode("\n", array_map(
            fn ($section): string => implode("\n", array_map(
                fn ($element): string => $this->elementText($element),
                [...$section->getHeaders(), $section, ...$section->getFooters()],
            )),
            $sections,
        ));
    }

    private function elementText(object $element): string
    {
        if ($element instanceof Table) {
            return implode("\n", array_map(
                fn ($row): string => implode("\t", array_map(
                    fn ($cell): string => $this->elementText($cell),
                    $row->getCells(),
                )),
                $element->getRows(),
            ));
        }
        if ($element instanceof TextBreak) {
            return "\n";
        }
        if ($element instanceof AbstractContainer) {
            $separator = $element instanceof TextRun ? '' : "\n";

            return implode($separator, array_map($this->elementText(...), $element->getElements()));
        }
        if ($element instanceof Title && is_object($element->getText())) {
            return $this->elementText($element->getText());
        }

        return method_exists($element, 'getText') ? (string) $element->getText() : '';
    }
}
