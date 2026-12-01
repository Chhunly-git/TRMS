<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbound_documents', function (Blueprint $table) {
            if (!Schema::hasColumn('inbound_documents', 'deleted_by')) {
                $table->foreignId('deleted_by')->nullable()->after('completed_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('inbound_documents', 'delete_reason')) {
                $table->text('delete_reason')->nullable()->after('deleted_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inbound_documents', function (Blueprint $table) {
            if (Schema::hasColumn('inbound_documents', 'deleted_by')) {
                $table->dropConstrainedForeignId('deleted_by');
            }
            if (Schema::hasColumn('inbound_documents', 'delete_reason')) {
                $table->dropColumn('delete_reason');
            }
        });
    }
};
