<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'saved_quick_phrases')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('saved_quick_phrases')->nullable()->after('permissions');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'saved_quick_phrases')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('saved_quick_phrases');
            });
        }
    }
};
