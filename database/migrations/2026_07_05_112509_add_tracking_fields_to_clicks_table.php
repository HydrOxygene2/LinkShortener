<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('clicks', function (Blueprint $table) {
            // Flag bot traffic so it can be filtered out of analytics.
            $table->boolean('is_bot')->default(false)->after('device_type');
            // Extracted referrer host (e.g. "twitter.com") for fast grouping.
            $table->string('referrer_domain', 255)->nullable()->after('referrer')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clicks', function (Blueprint $table) {
            $table->dropIndex(['referrer_domain']);
            $table->dropColumn(['is_bot', 'referrer_domain']);
        });
    }
};
