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
        if (!Schema::hasTable('inbound_document_response_links')) {
            Schema::create('inbound_document_response_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('response_id');
                $table->unsignedBigInteger('inbound_document_id');
                $table->unsignedSmallInteger('order_index')->default(0);
                $table->timestamps();

                $table->unique(['response_id', 'inbound_document_id'], 'resp_inbound_link_unique');
                $table->index('inbound_document_id', 'resp_inbound_link_doc_idx');

                $table->foreign('response_id')
                    ->references('id')
                    ->on('inbound_document_responses')
                    ->onDelete('cascade');

                $table->foreign('inbound_document_id')
                    ->references('id')
                    ->on('inbound_documents')
                    ->onDelete('cascade');
            });
        }

        // Auto-backfill existing single inbound_document_id links into pivot table
        $existing = DB::table('inbound_document_responses')
            ->whereNotNull('inbound_document_id')
            ->select('id', 'inbound_document_id', 'created_at', 'updated_at')
            ->get();

        foreach ($existing as $row) {
            DB::table('inbound_document_response_links')->insertOrIgnore([
                'response_id' => $row->id,
                'inbound_document_id' => $row->inbound_document_id,
                'order_index' => 0,
                'created_at' => $row->created_at ?? now(),
                'updated_at' => $row->updated_at ?? now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inbound_document_response_links');
    }
};
