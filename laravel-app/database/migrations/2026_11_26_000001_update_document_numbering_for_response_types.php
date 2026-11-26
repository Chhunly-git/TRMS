<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Update document_number_counters
        if (Schema::hasTable('document_number_counters')) {
            Schema::table('document_number_counters', function (Blueprint $table) {
                if (!Schema::hasColumn('document_number_counters', 'response_type')) {
                    $table->string('response_type', 50)->default('REPORT')->after('year');
                }

                // Drop old unique index if exists
                try {
                    $table->dropUnique('doc_counters_unit_year_unique');
                } catch (\Throwable $e) {
                    // Ignore if not present
                }
            });

            // Re-add compound unique index including response_type
            Schema::table('document_number_counters', function (Blueprint $table) {
                $table->unique(
                    ['issuing_unit_type', 'issuing_unit_id', 'year', 'response_type'],
                    'doc_counters_unit_year_type_unique'
                );
            });
        }

        // 2. Update inbound_document_responses unique constraint
        if (Schema::hasTable('inbound_document_responses')) {
            Schema::table('inbound_document_responses', function (Blueprint $table) {
                try {
                    $table->dropUnique('resp_unit_year_seq_unique');
                } catch (\Throwable $e) {
                    // Ignore if not present
                }

                // Add non-unique index on unit, response_type, year, seq to allow flexible editing
                $table->index(
                    ['issuing_unit_type', 'issuing_unit_id', 'response_type', 'number_year', 'number_seq'],
                    'resp_unit_type_year_seq_idx'
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('inbound_document_responses')) {
            Schema::table('inbound_document_responses', function (Blueprint $table) {
                try {
                    $table->dropIndex('resp_unit_type_year_seq_idx');
                    $table->unique(['issuing_unit_type', 'issuing_unit_id', 'number_year', 'number_seq'], 'resp_unit_year_seq_unique');
                } catch (\Throwable $e) {
                    // Ignore
                }
            });
        }

        if (Schema::hasTable('document_number_counters')) {
            Schema::table('document_number_counters', function (Blueprint $table) {
                try {
                    $table->dropUnique('doc_counters_unit_year_type_unique');
                } catch (\Throwable $e) {
                    // Ignore
                }

                if (Schema::hasColumn('document_number_counters', 'response_type')) {
                    $table->dropColumn('response_type');
                }

                $table->unique(['issuing_unit_type', 'issuing_unit_id', 'year'], 'doc_counters_unit_year_unique');
            });
        }
    }
};
