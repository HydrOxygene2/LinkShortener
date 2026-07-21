<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Persistent store for ERROR/CRITICAL log records (issue #45). Complements
     * the daily file channel (which Pail tails) with a queryable history.
     */
    public function up(): void
    {
        Schema::create('logs', function (Blueprint $table) {
            $table->id();
            // Monolog level: numeric-ish string ("error") + human name ("ERROR").
            $table->string('level', 20)->index();
            $table->string('level_name', 20);
            $table->text('message');
            $table->string('channel')->nullable();
            // Structured context; longText so large payloads/stack data fit.
            $table->longText('context')->nullable();
            $table->string('exception_class')->nullable();
            $table->string('file')->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->longText('trace')->nullable();
            // No FK: a log must survive deletion of the user it references.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('url')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logs');
    }
};
