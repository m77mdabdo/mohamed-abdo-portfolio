<?php

use App\Content\Publisher;
use App\Content\Subjects\ProjectSubject;
use App\Models\Project;
use Illuminate\Database\Migrations\Migration;

/**
 * The owner asked to take "Saudi Investment Check" off the website. The project is hidden, not deleted, so it can be
 * shown again from the dashboard (Projects → Visible on the site → Publish). If the project has unpublished changes,
 * they are not published by this step: the project is hidden in the draft and the owner publishes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $project = Project::query()->where('slug', 'saudi-investment-check')->first();
        if (! $project || ! $project->is_visible) {
            return;
        }
        $publisher = app(Publisher::class);
        $clean = ! $publisher->hasUnpublishedChanges(new ProjectSubject($project));
        $project->update(['is_visible' => false]);
        if ($clean) {
            $publisher->publish(new ProjectSubject($project->refresh()), null, 'Hidden from the website at the owner\'s request');
        }
    }

    public function down(): void
    {
        // Shown again from the dashboard if wanted.
    }
};
