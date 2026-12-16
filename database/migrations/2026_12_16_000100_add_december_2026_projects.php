<?php

use App\Content\Import\ReferenceImporter;
use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * Content update for a site that is already running (a new install gets the same content from db:seed):
 * - adds Nuzul (hotel booking) and Creative Store, after the existing projects, and publishes them;
 * - turns the old "Cashier System" entry into Restaurant POS with screenshots, only if the owner never edited it
 *   (the old /work/cashier address redirects to the new one).
 * Nothing the owner wrote is overwritten. Safe to run on an empty database: it then does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Page::query()->exists()) {
            return; // fresh install: db:seed imports everything
        }
        $importer = app(ReferenceImporter::class);
        $importer->replaceProject('cashier', 'Cashier System', 'restaurant-pos');
        $importer->addProjects(['nuzul', 'restaurant-pos', 'creative-store']);
    }

    public function down(): void
    {
        // Content stays: it is owned and edited from the dashboard from now on.
    }
};
