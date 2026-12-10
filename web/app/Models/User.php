<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'is_admin'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function canViewHorizon(): bool
    {
        return (bool) $this->is_admin;
    }

    /** True once this user has ever queued/run an ATS board check. */
    public function hasInitiatedAtsScrape(): bool
    {
        return $this->scrapeRuns()
            ->where('type', ScrapeRun::TYPE_CHECK_ATS)
            ->exists();
    }

    /** Non-admins get one manual ATS scrape ever; after that they rely on the daily schedule. */
    public function canStartFirstAtsScrape(): bool
    {
        return ! $this->is_admin && ! $this->hasInitiatedAtsScrape();
    }

    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function scraperSetting(): HasOne
    {
        return $this->hasOne(ScraperSetting::class);
    }

    public function scrapeRuns(): HasMany
    {
        return $this->hasMany(ScrapeRun::class);
    }

    public function jobMatches(): HasMany
    {
        return $this->hasMany(UserJobMatch::class);
    }

    public function matchedJobPostings(): BelongsToMany
    {
        return $this->belongsToMany(JobPosting::class, 'user_job_matches')
            ->withPivot(['scrape_run_id', 'first_matched_at', 'last_matched_at'])
            ->withTimestamps();
    }

    public function applicantProfile(): HasOne
    {
        return $this->hasOne(ApplicantProfile::class);
    }

    public function googleAccount(): HasOne
    {
        return $this->hasOne(UserGoogleAccount::class);
    }

    public function resumeSettings(): HasOne
    {
        return $this->hasOne(UserResumeSetting::class);
    }

    public function profileJobTitles(): HasMany
    {
        return $this->hasMany(ProfileJobTitle::class);
    }

    public function profileKeywords(): HasMany
    {
        return $this->hasMany(ProfileKeyword::class);
    }

    public function profileSkills(): HasMany
    {
        return $this->hasMany(ProfileSkill::class);
    }

    public function profileEmployments(): HasMany
    {
        return $this->hasMany(ProfileEmployment::class);
    }

    public function profileBullets(): HasMany
    {
        return $this->hasMany(ProfileBullet::class);
    }

    public function profileBulletKeywords(): HasMany
    {
        return $this->hasMany(ProfileBulletKeyword::class);
    }

    public function profileSummaries(): HasMany
    {
        return $this->hasMany(ProfileSummary::class);
    }

    public function profileResumeImports(): HasMany
    {
        return $this->hasMany(ProfileResumeImport::class);
    }

    public function trackerColumns(): HasMany
    {
        return $this->hasMany(TrackerColumn::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }
}
