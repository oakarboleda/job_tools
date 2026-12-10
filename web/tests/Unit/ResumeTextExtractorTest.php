<?php

namespace Tests\Unit;

use App\Services\ResumeImportException;
use App\Services\ResumeTextExtractor;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PHPUnit\Framework\TestCase;

class ResumeTextExtractorTest extends TestCase
{
    public function test_extracts_selectable_text_from_pdf(): void
    {
        $path = dirname(__DIR__).'/Fixtures/profile-resume.pdf';

        $this->assertSame('Ada Lovelace', (new ResumeTextExtractor)->extract($path, 'pdf'));
    }

    public function test_extracts_docx_header_split_runs_and_table_cells(): void
    {
        $document = new PhpWord;
        $section = $document->addSection();
        $section->addHeader()->addText('ada@example.org');
        $paragraph = $section->addTextRun();
        $paragraph->addText('Ada ');
        $paragraph->addText('Lovelace', ['bold' => true]);
        $section->addTable()->addRow()->addCell()->addText('Analytical Engines');

        $path = tempnam(sys_get_temp_dir(), 'resume-docx-');
        try {
            IOFactory::createWriter($document, 'Word2007')->save($path);

            $this->assertSame(
                "ada@example.org\nAda Lovelace\nAnalytical Engines",
                (new ResumeTextExtractor)->extract($path, 'docx'),
            );
        } finally {
            unlink($path);
        }
    }

    public function test_rejects_invalid_utf8_in_txt(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'resume-txt-');
        try {
            file_put_contents($path, "Name\n\xFF");

            $this->expectException(ResumeImportException::class);
            $this->expectExceptionMessage('does not contain valid UTF-8');
            (new ResumeTextExtractor)->extract($path, 'txt');
        } finally {
            unlink($path);
        }
    }
}
