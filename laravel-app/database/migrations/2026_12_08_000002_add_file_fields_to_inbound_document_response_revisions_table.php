<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('inbound_document_response_revisions')) {
            Schema::table('inbound_document_response_revisions', function (Blueprint $table) {
                if (!Schema::hasColumn('inbound_document_response_revisions', 'file_path')) {
                    $table->string('file_path', 500)->nullable()->after('change_summary');
                }
                if (!Schema::hasColumn('inbound_document_response_revisions', 'file_name')) {
                    $table->string('file_name', 255)->nullable()->after('file_path');
                }
                if (!Schema::hasColumn('inbound_document_response_revisions', 'revision_type')) {
                    $table->string('revision_type', 50)->nullable()->after('file_name');
                }
                if (!Schema::hasColumn('inbound_document_response_revisions', 'round_number')) {
                    $table->unsignedTinyInteger('round_number')->default(1)->after('revision_type');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inbound_document_response_revisions')) {
            Schema::table('inbound_document_response_revisions', function (Blueprint $table) {
                $cols = [];
                foreach (['file_path', 'file_name', 'revision_type', 'round_number'] as $col) {
                    if (Schema::hasColumn('inbound_document_response_revisions', $col)) {
                        $cols[] = $col;
                    }
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
