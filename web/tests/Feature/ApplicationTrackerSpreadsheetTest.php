<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\TrackerCell;
use App\Models\TrackerColumn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesJobPostings;
use Tests\TestCase;

class ApplicationTrackerSpreadsheetTest extends TestCase
{
    use MakesJobPostings;
    use RefreshDatabase;

    public function test_tracker_includes_custom_columns_and_cells(): void
    {
        $user = User::factory()->create();
        $column = TrackerColumn::create([
            'user_id' => $user->id,
            'name' => 'Salary',
            'position' => 1,
        ]);
        $application = JobApplication::create([
            'user_id' => $user->id,
            'job_posting_id' => $this->makeJob()->id,
            'status' => 'saved',
        ]);
        TrackerCell::create([
            'job_application_id' => $application->id,
            'tracker_column_id' => $column->id,
            'value' => '$160k',
        ]);

        $this->actingAs($user)->get('/tracker')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tracker/Index')
                ->has('columns', 1)
                ->where('columns.0.name', 'Salary')
                ->where('applications.0.cells.'.$column->id, '$160k')
            );
    }

    public function test_user_can_add_a_row_and_column_and_edit_cells(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/tracker/rows', [
                'title' => 'Staff Engineer',
                'company' => 'Nova',
                'location' => 'Remote',
                'status' => 'saved',
            ])
            ->assertRedirect();

        $application = JobApplication::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Staff Engineer', $application->jobPosting->title);
        $this->assertSame('manual', $application->jobPosting->source);

        $this->actingAs($user)
            ->post('/tracker/columns', ['name' => 'Recruiter'])
            ->assertRedirect();

        $column = TrackerColumn::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Recruiter', $column->name);

        $this->actingAs($user)
            ->patch("/tracker/{$application->id}/cells/{$column->id}", ['value' => 'Alex'])
            ->assertRedirect();

        $this->assertDatabaseHas('tracker_cells', [
            'job_application_id' => $application->id,
            'tracker_column_id' => $column->id,
            'value' => 'Alex',
        ]);

        $this->actingAs($user)
            ->patch("/tracker/{$application->id}/job", [
                'title' => 'Principal Engineer',
                'company' => 'Nova Labs',
            ])
            ->assertRedirect();

        $application->refresh()->load('jobPosting');
        $this->assertSame('Principal Engineer', $application->jobPosting->title);
        $this->assertSame('Nova Labs', $application->jobPosting->company);
    }

    public function test_users_cannot_edit_another_users_columns_or_cells(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $column = TrackerColumn::create([
            'user_id' => $owner->id,
            'name' => 'Secret',
            'position' => 1,
        ]);
        $application = JobApplication::create([
            'user_id' => $owner->id,
            'job_posting_id' => $this->makeJob()->id,
            'status' => 'saved',
        ]);

        $this->actingAs($intruder)
            ->patch("/tracker/columns/{$column->id}", ['name' => 'Hacked'])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->patch("/tracker/{$application->id}/cells/{$column->id}", ['value' => 'nope'])
            ->assertForbidden();

        $this->assertSame('Secret', $column->fresh()->name);
        $this->assertDatabaseMissing('tracker_cells', [
            'job_application_id' => $application->id,
            'tracker_column_id' => $column->id,
        ]);
    }

    public function test_deleting_a_column_removes_its_cells(): void
    {
        $user = User::factory()->create();
        $column = TrackerColumn::create([
            'user_id' => $user->id,
            'name' => 'Temp',
            'position' => 1,
        ]);
        $application = JobApplication::create([
            'user_id' => $user->id,
            'job_posting_id' => $this->makeJob()->id,
            'status' => 'saved',
        ]);
        TrackerCell::create([
            'job_application_id' => $application->id,
            'tracker_column_id' => $column->id,
            'value' => 'x',
        ]);

        $this->actingAs($user)
            ->delete("/tracker/columns/{$column->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('tracker_columns', ['id' => $column->id]);
        $this->assertDatabaseMissing('tracker_cells', [
            'tracker_column_id' => $column->id,
        ]);
    }
}
