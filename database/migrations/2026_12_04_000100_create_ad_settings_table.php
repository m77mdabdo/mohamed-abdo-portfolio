<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Settings of the ads dashboard (tracking pixels, consent banner). One row per key; "tracking" holds the
         * public IDs, "tracking_secrets" holds server-side API tokens, encrypted with APP_KEY.
         */
        Schema::create('ad_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->longText('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_settings');
    }
};
