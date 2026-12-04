<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Advertising campaigns run by media buyers. utm_campaign links visits and leads to the campaign.
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('platform', 20);                       // meta | google | tiktok | snapchat | linkedin | x | other
            $table->string('objective', 30)->nullable();          // leads | traffic | awareness | conversions | messages
            $table->string('status', 12)->default('draft');       // draft | active | paused | ended
            $table->string('utm_source', 100);
            $table->string('utm_medium', 100)->default('cpc');
            $table->string('utm_campaign', 150)->unique();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('budget', 12, 2)->nullable();
            $table->string('budget_type', 10)->default('daily');  // daily | lifetime
            $table->char('currency', 3)->default('USD');
            $table->decimal('target_cpl', 12, 2)->nullable();      // cost per lead the buyer aims for
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_on']);
        });

        // Daily numbers copied from the ad platform (spend, impressions, clicks) to compute CPL, CPC and CTR.
        Schema::create('campaign_spends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedBigInteger('impressions')->nullable();
            $table->unsignedInteger('clicks')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'date']);
            $table->index('date');
        });

        // Landing pages for campaigns, built from the section library. A variant (A/B test) points at its parent.
        Schema::create('landing_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('landing_pages')->cascadeOnDelete();
            $table->string('variant_label', 20)->default('A');
            $table->unsignedTinyInteger('weight')->default(50);   // share of visitors in an A/B test
            $table->string('slug', 80)->unique();
            $table->json('title');
            $table->json('seo')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('focused')->default(true);            // hide the site menu and footer links
            $table->unsignedInteger('lock_version')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['parent_id', 'is_active']);
        });

        Schema::create('landing_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->constrained()->cascadeOnDelete();
            $table->string('uid', 26)->unique();
            $table->string('type', 40);
            $table->string('preset', 40)->nullable();
            $table->string('anchor', 60)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->json('data');
            $table->timestamps();
            $table->index(['landing_page_id', 'sort_order', 'id']);
        });

        // Saved campaign links (UTM builder).
        Schema::create('tracking_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label', 120);
            $table->string('destination', 12);                    // landing | page | home
            $table->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete();
            $table->string('page_slug', 80)->nullable();
            $table->string('locale', 5)->default('ar');
            $table->string('utm_source', 100);
            $table->string('utm_medium', 100);
            $table->string('utm_campaign', 150);
            $table->string('utm_term', 150)->nullable();
            $table->string('utm_content', 150)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Visits per day and source (attributed arrivals and landing page views). One row per combination,
        // incremented in place, so reports read a few hundred rows instead of every visit.
        Schema::create('ad_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('source', 100);
            $table->string('medium', 100);
            $table->string('campaign', 150)->default('');
            $table->unsignedBigInteger('landing_page_id')->default(0);
            $table->unsignedInteger('visits')->default(0);
            $table->unique(['date', 'source', 'medium', 'campaign', 'landing_page_id'], 'ad_daily_stats_bucket');
            $table->index(['campaign', 'date']);
            $table->index(['landing_page_id', 'date']);
        });

        // Leads: where each contact message came from, plus the media buyer's pipeline.
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('phone', 40)->nullable()->after('email');
            $table->foreignId('landing_page_id')->nullable()->after('locale')->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->after('landing_page_id')->constrained()->nullOnDelete();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 150)->nullable();
            $table->string('utm_term', 150)->nullable();
            $table->string('utm_content', 150)->nullable();
            $table->string('click_id_type', 20)->nullable();
            $table->string('click_id', 255)->nullable();
            $table->string('referrer_host', 190)->nullable();
            $table->string('landing_path', 255)->nullable();
            $table->string('lead_stage', 16)->default('new');     // new | contacted | qualified | won | lost | spam
            $table->decimal('lead_value', 12, 2)->nullable();
            $table->text('lead_notes')->nullable();
            $table->json('server_events')->nullable();             // result of server-side conversions per platform
            $table->index(['campaign_id', 'created_at']);
            $table->index(['utm_source', 'created_at']);
            $table->index(['landing_page_id', 'created_at']);
            $table->index(['lead_stage', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropIndex(['campaign_id', 'created_at']);
            $table->dropIndex(['utm_source', 'created_at']);
            $table->dropIndex(['landing_page_id', 'created_at']);
            $table->dropIndex(['lead_stage', 'created_at']);
            $table->dropConstrainedForeignId('landing_page_id');
            $table->dropConstrainedForeignId('campaign_id');
            $table->dropColumn(['phone', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'click_id_type',
                'click_id', 'referrer_host', 'landing_path', 'lead_stage', 'lead_value', 'lead_notes', 'server_events']);
        });
        foreach (['ad_daily_stats', 'tracking_links', 'landing_sections', 'landing_pages', 'campaign_spends', 'campaigns'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
