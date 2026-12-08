<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProfileLibrarySchema
{
    public const SECTIONS = [
        'jobTitles' => [
            'relation' => 'profileJobTitles',
            'id' => 'id',
            'fields' => ['jobTitle', 'approved', 'evidence', 'reviewNotes'],
            'references' => [],
        ],
        'keywords' => [
            'relation' => 'profileKeywords',
            'id' => 'id',
            'fields' => ['primaryKeyword', 'alternateTerminology', 'category', 'status', 'source'],
            'references' => [],
        ],
        'skills' => [
            'relation' => 'profileSkills',
            'id' => 'skillId',
            'fields' => ['skill', 'category', 'lastUsed', 'verified', 'source', 'reviewNotes'],
            'references' => [],
        ],
        'employment' => [
            'relation' => 'profileEmployments',
            'id' => 'employerId',
            'fields' => ['company', 'originalTitle', 'start', 'end', 'location', 'employmentType', 'source', 'status', 'documentation', 'reviewNotes'],
            'references' => [],
        ],
        'bullets' => [
            'relation' => 'profileBullets',
            'id' => 'bulletId',
            'fields' => ['existingBullet', 'status', 'metricsOutcomes', 'source', 'sourceLocation', 'documentation', 'reviewNotes'],
            'references' => ['employerId' => ['employment_id', 'employment']],
        ],
        'bulletKeywords' => [
            'relation' => 'profileBulletKeywords',
            'id' => null,
            'fields' => ['mappingStatus', 'source'],
            'references' => ['bulletId' => ['bullet_id', 'bullets'], 'keywordId' => ['keyword_id', 'keywords']],
        ],
        'summaries' => [
            'relation' => 'profileSummaries',
            'id' => 'summaryId',
            'fields' => ['summary', 'focus', 'status', 'source', 'reviewNotes'],
            'references' => [],
        ],
    ];

    public const CONTACT_LIMITS = [
        'firstName' => 120, 'lastName' => 120, 'email' => 255, 'phone' => 64,
        'city' => 120, 'state' => 120, 'postalCode' => 32, 'country' => 120,
        'linkedin' => 500, 'github' => 500, 'website' => 500,
    ];

    public static function validate(array $input): array
    {
        $rules = [];
        foreach (self::SECTIONS as $section => $definition) {
            $identifiers = array_keys($definition['references']);
            if ($definition['id'] !== null) {
                $identifiers[] = $definition['id'];
            }

            $fields = $definition['fields'];
            if ($section === 'bulletKeywords') {
                $fields[] = 'keyword';
                $rules['bulletKeywords.*.keyword'] = ['nullable', 'string', 'max:6000'];
            }
            $rules[$section] = ['present', 'array', 'list', 'max:2000'];
            $rules["$section.*"] = ['array:'.implode(',', [...$identifiers, ...$fields])];
            foreach ($identifiers as $identifier) {
                $rules["$section.*.$identifier"] = ['required', 'string', 'max:100'];
            }
            foreach ($definition['fields'] as $index => $field) {
                $rules["$section.*.$field"] = $index === 0 && $definition['id'] !== null
                    ? ['required', 'string', 'max:6000']
                    : ['nullable', 'string', 'max:6000'];
            }
            if ($definition['id'] !== null) {
                $rules["$section.*.{$definition['id']}"][] = 'distinct:strict';
            }
        }

        $library = Validator::make($input, $rules)->validate();
        $ids = [];
        $pairs = [];
        foreach (self::SECTIONS as $section => $definition) {
            foreach ($library[$section] as $index => &$row) {
                foreach ($definition['fields'] as $field) {
                    $row[$field] = trim($row[$field] ?? '');
                }
                foreach ($definition['references'] as $field => [, $parent]) {
                    if (! isset($ids[$parent][$row[$field]])) {
                        throw ValidationException::withMessages(["$section.$index.$field" => 'Select a row from this profile library.']);
                    }
                }
                if ($definition['id'] !== null) {
                    $ids[$section][$row[$definition['id']]] = true;
                } else {
                    if (isset($pairs[$row['bulletId']][$row['keywordId']])) {
                        throw ValidationException::withMessages(["$section.$index.keywordId" => 'This keyword is already linked to the bullet.']);
                    }
                    $pairs[$row['bulletId']][$row['keywordId']] = true;
                }
            }
            unset($row);
        }

        return $library;
    }

    public static function parserSchema(): array
    {
        $string = ['type' => 'string'];
        $properties = [
            'contact' => self::object(array_fill_keys(array_keys(self::CONTACT_LIMITS), $string)),
        ];
        foreach (self::SECTIONS as $section => $definition) {
            $fields = [...$definition['fields'], ...array_keys($definition['references'])];
            if ($definition['id'] !== null) {
                $fields[] = $definition['id'];
            }
            if ($section === 'bulletKeywords') {
                $fields[] = 'keyword';
            }

            $properties[$section] = [
                'type' => 'array',
                'items' => self::object(array_fill_keys($fields, $string)),
            ];
        }

        return self::object($properties);
    }

    private static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
