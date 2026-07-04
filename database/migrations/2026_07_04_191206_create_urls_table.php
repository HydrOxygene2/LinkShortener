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
        Schema::create('urls', function (Blueprint $table) {
            $table->bigIncrements('id');
            // Owner of the link. Nullable so guests can create links; if the
            // user is deleted their links are kept but detached (nullOnDelete).
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('original_url');
            $table->string('slug', 20)->unique();
            $table->string('title', 255)->nullable();
            $table->boolean('is_custom_slug')->default(false);
            $table->string('password')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->unsignedInteger('max_clicks')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('click_count')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('urls');
    }
};
