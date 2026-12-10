<?php

namespace Tests\Unit;

use App\Services\ResumeDocxExporter;
use PhpOffice\PhpWord\IOFactory;
use Tests\TestCase;
use ZipArchive;

class ResumeDocxExporterTest extends TestCase
{
    public function test_docx_escapes_xml_special_characters_so_files_open(): void
    {
        $phpWord = (new ResumeDocxExporter)->build([
            'title' => 'Software Engineer <Backend>',
            'company' => 'Acme & Co',
            'contact' => [
                'firstName' => 'Ada',
                'lastName' => 'Lovelace',
                'email' => 'ada@example.com',
            ],
            'summary' => 'Built reporting tools <safely> & "fast".',
            'skills' => ['PHP', 'C++'],
            'employment' => [[
                'employerId' => 'role',
                'company' => 'Previous & Current',
                'originalTitle' => 'Backend Engineer',
                'start' => '2020',
                'end' => '2024',
            ]],
            'bullets' => [[
                'employerId' => 'role',
                'text' => 'Shipped APIs with <tags> & ampersands.',
            ]],
        ]);

        $path = tempnam(sys_get_temp_dir(), 'resume-docx-test-');
        $this->assertNotFalse($path);
        $docxPath = $path.'.docx';
        @unlink($path);
        IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($docxPath));
        $documentXml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($docxPath);

        $this->assertIsString($documentXml);
        $this->assertStringContainsString('&lt;safely&gt;', $documentXml);
        $this->assertStringContainsString('&amp;', $documentXml);
        $this->assertStringNotContainsString('tools <safely>', $documentXml);

        libxml_use_internal_errors(true);
        $this->assertNotFalse(simplexml_load_string($documentXml), implode('; ', array_map(
            static fn ($error): string => trim($error->message),
            libxml_get_errors(),
        )));
    }
}
