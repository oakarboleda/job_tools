<?php

namespace App\Services;

class ResumeTemplate
{
    public function render(array $snapshot): string
    {
        $contact = $snapshot['contact'];
        $location = $this->join([
            $contact['city'] ?? null, $contact['state'] ?? null, $contact['postalCode'] ?? null, $contact['country'] ?? null,
        ], ', ');

        $bullets = [];
        foreach ($snapshot['bullets'] as $bullet) {
            $bullets[$bullet['employerId']][] = $bullet['text'];
        }

        $experience = array_map(fn (array $employment): array => [
            'heading' => $this->join([$employment['originalTitle'], $employment['company']]),
            'details' => $this->join([
                $this->join([$employment['start'], $employment['end']], ' – '),
                $employment['location'] ?? null,
                $employment['employmentType'] ?? null,
            ]),
            'bullets' => $bullets[$employment['employerId']] ?? [],
        ], $snapshot['employment']);

        return view('resumes.template', [
            'fullName' => $this->join([$contact['firstName'] ?? null, $contact['lastName'] ?? null], ' '),
            'targetTitle' => $snapshot['title'],
            'contactLine' => $this->join([
                $contact['email'] ?? null, $contact['phone'] ?? null, $location,
                $contact['website'] ?? null, $contact['linkedin'] ?? null, $contact['github'] ?? null,
            ]),
            'professionalSummary' => $snapshot['summary'] ?? '',
            'experience' => $experience,
            'technicalSkills' => $this->join($snapshot['skills'] ?? [], ', '),
        ])->render();
    }

    private function join(array $parts, string $separator = ' · '): string
    {
        return implode($separator, array_filter($parts, fn (?string $part): bool => $part !== null && trim($part) !== ''));
    }
}
