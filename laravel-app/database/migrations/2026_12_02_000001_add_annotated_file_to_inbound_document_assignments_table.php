<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbound_document_assignments', function (Blueprint $table) {
            if (!Schema::hasColumn('inbound_document_assignments', 'annotated_file_path')) {
                $table->string('annotated_file_path', 255)->nullable()->after('instruction');
            }
            if (!Schema::hasColumn('inbound_document_assignments', 'annotated_file_name')) {
                $table->string('annotated_file_name', 255)->nullable()->after('annotated_file_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inbound_document_assignments', function (Blueprint $table) {
            if (Schema::hasColumn('inbound_document_assignments', 'annotated_file_name')) {
                $table->dropColumn('annotated_file_name');
            }
            if (Schema::hasColumn('inbound_document_assignments', 'annotated_file_path')) {
                $table->dropColumn('annotated_file_path');
            }
        });
    }
};
