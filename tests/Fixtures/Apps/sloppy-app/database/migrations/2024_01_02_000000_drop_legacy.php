<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function ($table) {
            $table->dropColumn('legacy_flag');
        });
    }

    public function down(): void
    {
        // TODO: figure out rollback later
    }
};
