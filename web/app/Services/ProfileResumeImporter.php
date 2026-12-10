<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProfileResumeImporter
{
    public function __construct(
        private ResumeTextExtractor $extractor,
        private ResumeStructureParser $parser,
        private ProfileLibraryMerger $merger,
    ) {}

    public function import(User $user, UploadedFile $file): void
    {
        $disk = Storage::disk('profile-resumes');
        $extension = strtolower($file->getClientOriginalExtension());
        try {
            $path = $disk->putFileAs((string) $user->id, $file, Str::ulid().'.'.$extension);
        } catch (Throwable $exception) {
            report($exception);

            throw new ResumeImportException('The uploaded resume could not be stored. Try again.');
        }

        try {
            $import = $user->profileResumeImports()->create([
                'original_filename' => Str::limit($file->getClientOriginalName(), 255, ''),
                'mime' => $file->getMimeType(),
                'storage_path' => $path,
                'status' => 'processing',
            ]);
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        try {
            $text = $this->extractor->extract($disk->path($path), $extension);
            $import->update(['extracted_text_hash' => hash('sha256', $text)]);
            $parsed = $this->parser->parse($text);

            DB::transaction(function () use ($user, $import, $parsed): void {
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->merger->merge($user, $parsed['library']);
                $this->fillContact($user, $parsed['contact']);
                $import->update(['status' => 'completed']);
            });
        } catch (Throwable $exception) {
            $message = $exception instanceof ResumeImportException
                ? $exception->getMessage()
                : 'The resume could not be imported. Try again.';
            if (! $exception instanceof ResumeImportException) {
                logger()->error('Profile resume import failed.', ['import_id' => $import->id, 'exception_type' => $exception::class]);
            }
            $import->update(['status' => 'failed', 'error' => $message]);

            throw new ResumeImportException($message);
        }
    }

    private function fillContact(User $user, array $contact): void
    {
        if ($contact === []) {
            return;
        }

        $profile = $user->applicantProfile()->firstOrNew();
        foreach ($contact as $field => $value) {
            $column = Str::snake($field);
            if (blank($profile->{$column})) {
                $profile->{$column} = $value;
            }
        }
        if ($profile->isDirty()) {
            $profile->save();
        }
    }
}
