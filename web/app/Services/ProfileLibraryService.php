<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfileLibraryService
{
    public function __construct(private ProfileLibrarySorter $sorter = new ProfileLibrarySorter) {}

    public function load(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            User::query()->whereKey($user->id)->sharedLock()->firstOrFail();

            return $this->readSections($user);
        });
    }

    private function readSections(User $user): array
    {
        $library = [];
        foreach (ProfileLibrarySchema::SECTIONS as $section => $definition) {
            $models = $user->{$definition['relation']}()->orderBy('id')->get();
            $library[$section] = $models->map(function ($model) use ($definition): array {
                $row = [];
                if ($definition['id'] !== null) {
                    $row[$definition['id']] = $model->id;
                }
                foreach ($definition['fields'] as $field) {
                    $row[$field] = $model->{Str::snake($field)};
                }
                foreach ($definition['references'] as $field => [$column]) {
                    $row[$field] = $model->{$column};
                }

                return $row;
            })->all();
        }

        $keywords = array_column($library['keywords'], 'primaryKeyword', 'id');
        foreach ($library['bulletKeywords'] as &$mapping) {
            $mapping['keyword'] = $keywords[$mapping['keywordId']];
        }
        unset($mapping);

        return $this->sorter->sort($library + ['resumeHistory' => []]);
    }

    public function replace(User $user, array $library, ?string $version): void
    {
        DB::transaction(function () use ($user, $library, $version): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($version !== null && $version !== $this->version($this->readSections($user))) {
                throw ValidationException::withMessages(['library' => 'The profile library changed in another request. Reload Profile before saving.']);
            }

            $this->persist($user, $library, replace: true);
        });
    }

    public function version(array $library): string
    {
        return hash('sha256', json_encode($library, JSON_THROW_ON_ERROR));
    }

    /** Call inside a transaction holding the user's row lock. */
    public function persist(User $user, array $library, bool $replace): void
    {
        $ids = [];
        $keep = [];
        foreach (ProfileLibrarySchema::SECTIONS as $section => $definition) {
            $relation = $user->{$definition['relation']}();
            $existing = $replace ? $relation->get()->keyBy('id') : collect();
            $existingMappings = $section === 'bulletKeywords' && $replace
                ? $existing->keyBy(fn ($row) => $row->bullet_id.'/'.$row->keyword_id)
                : collect();
            $keep[$section] = [];

            foreach ($library[$section] as $row) {
                $attributes = [];
                foreach ($definition['fields'] as $field) {
                    $attributes[Str::snake($field)] = $row[$field];
                }
                foreach ($definition['references'] as $field => [$column, $parent]) {
                    $attributes[$column] = $ids[$parent][$row[$field]] ?? $row[$field];
                }

                $clientId = $definition['id'] === null ? null : $row[$definition['id']];
                $model = $clientId !== null
                    ? $existing->get($clientId)
                    : $existingMappings->get($attributes['bullet_id'].'/'.$attributes['keyword_id']);

                if ($model === null) {
                    $model = $relation->create($attributes);
                } else {
                    $model->fill($attributes)->save();
                }
                if ($clientId !== null) {
                    $ids[$section][$clientId] = $model->id;
                }
                $keep[$section][] = $model->id;
            }
        }

        if ($replace) {
            foreach (array_reverse(ProfileLibrarySchema::SECTIONS, preserve_keys: true) as $section => $definition) {
                $user->{$definition['relation']}()->whereNotIn('id', $keep[$section])->delete();
            }
        }
    }
}
