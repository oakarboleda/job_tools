<?php

namespace App\Services;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

class ResumeDocxExporter
{
    /**
     * Build an ATS-friendly .docx from a profile résumé snapshot.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function build(array $snapshot): PhpWord
    {
        // Without this, &, <, and > in résumé text corrupt document.xml.
        Settings::setOutputEscapingEnabled(true);

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(11);

        $phpWord->addTitleStyle(1, ['bold' => true, 'size' => 22, 'name' => 'Calibri'], ['spaceAfter' => 60]);
        $phpWord->addTitleStyle(2, ['bold' => true, 'size' => 13, 'name' => 'Calibri'], ['spaceBefore' => 200, 'spaceAfter' => 80]);
        $phpWord->addTitleStyle(3, ['bold' => true, 'size' => 11, 'name' => 'Calibri'], ['spaceBefore' => 120, 'spaceAfter' => 40]);

        $section = $phpWord->addSection([
            'marginTop' => 720,
            'marginBottom' => 720,
            'marginLeft' => 720,
            'marginRight' => 720,
        ]);

        $contact = is_array($snapshot['contact'] ?? null) ? $snapshot['contact'] : [];
        $fullName = $this->join([
            $contact['firstName'] ?? null,
            $contact['lastName'] ?? null,
        ], ' ');
        $headline = trim((string) ($snapshot['title'] ?? ''));
        $location = $this->join([
            $contact['city'] ?? null,
            $contact['state'] ?? null,
            $contact['postalCode'] ?? null,
            $contact['country'] ?? null,
        ], ', ');
        $contactLine = $this->join([
            $contact['email'] ?? null,
            $contact['phone'] ?? null,
            $location,
            $contact['website'] ?? null,
            $contact['linkedin'] ?? null,
            $contact['github'] ?? null,
        ], ' · ');

        if ($fullName !== '') {
            $section->addTitle($fullName, 1);
            if ($headline !== '') {
                $section->addText($headline, ['bold' => true, 'size' => 12], ['spaceAfter' => 40]);
            }
        } elseif ($headline !== '') {
            $section->addTitle($headline, 1);
        }

        if ($contactLine !== '') {
            $section->addText($contactLine, ['size' => 10], ['spaceAfter' => 120]);
        }

        $summary = trim((string) ($snapshot['summary'] ?? ''));
        if ($summary !== '') {
            $section->addTitle('Professional Summary', 2);
            $section->addText($summary, ['size' => 11], ['spaceAfter' => 80]);
        }

        $bulletsByEmployer = [];
        foreach ($snapshot['bullets'] ?? [] as $bullet) {
            if (! is_array($bullet)) {
                continue;
            }
            $employerId = (string) ($bullet['employerId'] ?? '');
            $text = trim((string) ($bullet['text'] ?? ''));
            if ($employerId === '' || $text === '') {
                continue;
            }
            $bulletsByEmployer[$employerId][] = $text;
        }

        $employment = is_array($snapshot['employment'] ?? null) ? $snapshot['employment'] : [];
        if ($employment !== []) {
            $section->addTitle('Experience', 2);
            foreach ($employment as $role) {
                if (! is_array($role)) {
                    continue;
                }
                $heading = $this->join([
                    $role['company'] ?? null,
                    $role['originalTitle'] ?? null,
                ]);
                if ($heading !== '') {
                    $section->addTitle($heading, 3);
                }
                $details = $this->join([
                    $this->join([$role['start'] ?? null, $role['end'] ?? null], ' – '),
                    $role['location'] ?? null,
                    $role['employmentType'] ?? null,
                ]);
                if ($details !== '') {
                    $section->addText($details, ['size' => 10, 'italic' => true], ['spaceAfter' => 40]);
                }
                foreach ($bulletsByEmployer[(string) ($role['employerId'] ?? '')] ?? [] as $bulletText) {
                    $section->addListItem($bulletText, 0, ['size' => 11]);
                }
            }
        }

        $skills = $this->join(is_array($snapshot['skills'] ?? null) ? $snapshot['skills'] : [], ', ');
        if ($skills !== '') {
            $section->addTitle('Technical Skills', 2);
            $section->addText($skills, ['size' => 11]);
        }

        return $phpWord;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function download(array $snapshot, string $filename): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $phpWord = $this->build($snapshot);
        $path = tempnam(sys_get_temp_dir(), 'resume-docx-');
        if ($path === false) {
            abort(500, 'Could not create a temporary résumé file.');
        }

        $docxPath = $path.'.docx';
        @unlink($path);
        IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

        return response()->download($docxPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @param  array<int, mixed>  $parts
     */
    private function join(array $parts, string $separator = ' · '): string
    {
        $clean = [];
        foreach ($parts as $part) {
            if (! is_string($part) && ! is_numeric($part)) {
                continue;
            }
            $trimmed = trim((string) $part);
            if ($trimmed !== '') {
                $clean[] = $trimmed;
            }
        }

        return implode($separator, $clean);
    }
}
