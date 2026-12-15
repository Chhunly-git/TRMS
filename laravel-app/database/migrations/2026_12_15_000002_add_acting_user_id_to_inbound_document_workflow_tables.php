<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * កត់ត្រាអ្នកដែលបានចុចពិតប្រាកដ ពេលធ្វើការជំនួស (Acting)
     * user_id / assigned_by = អ្នកដែលត្រូវបានជំនួស, acting_user_id = អ្នកធ្វើការជំនួស
     */
    public function up(): void
    {
        foreach (['inbound_document_movements', 'inbound_document_assignments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->unsignedBigInteger('acting_user_id')->nullable()->after('id');
                $table->foreign('acting_user_id', "{$tableName}_acting_user_fk")
                    ->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['inbound_document_movements', 'inbound_document_assignments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropForeign("{$tableName}_acting_user_fk");
                $table->dropColumn('acting_user_id');
            });
        }
    }
};
