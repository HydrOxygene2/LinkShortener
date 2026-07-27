<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the admin log viewer's filters (issue #55).
     *
     * Every index is named explicitly so down() removes exactly what up()
     * added rather than depending on the generated-name convention.
     *
     * Deliberately not indexed: `message`/`context` (TEXT/LONGTEXT) and `url`
     * are only ever queried with a leading-wildcard LIKE, which no B-tree can
     * serve — an index there would cost writes and buy nothing.
     */
    public function up(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            // Composite for the common "one level, newest first" browse; the
            // single-column level/created_at indexes from the create migration
            // stay in place and still serve their own queries.
            $table->index(['level', 'created_at'], 'logs_level_created_at_index');
            $table->index('channel', 'logs_channel_index');
            $table->index('user_id', 'logs_user_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->dropIndex('logs_level_created_at_index');
            $table->dropIndex('logs_channel_index');
            $table->dropIndex('logs_user_id_index');
        });
    }
};
