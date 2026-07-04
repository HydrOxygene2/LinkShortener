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
        Schema::create('clicks', function (Blueprint $table) {
            $table->bigIncrements('id');
            // Parent URL. When a URL is deleted, its click history goes too.
            $table->foreignId('url_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('referrer', 2048)->nullable();
            $table->string('browser', 50)->nullable();
            $table->string('browser_version', 20)->nullable();
            $table->string('os', 50)->nullable();
            $table->string('device_type', 20)->nullable();
            $table->string('country', 2)->nullable()->index();
            $table->string('city', 100)->nullable();
            // Only created_at is needed (clicks are never updated).
            $table->timestamp('created_at')->useCurrent()->index();

            // Composite index for time-series queries scoped to a URL,
            // e.g. "clicks for URL X between two dates".
            $table->index(['url_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clicks');
    }
};
