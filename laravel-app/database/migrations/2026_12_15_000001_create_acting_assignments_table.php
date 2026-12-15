<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ការចាត់តាំងធ្វើការជំនួស (Acting / Handover)
     * acting_user_id ធ្វើការជំនួស principal_user_id ក្នុងរយៈពេល starts_at → ends_at
     */
    public function up(): void
    {
        Schema::create('acting_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('acting_user_id');
            $table->unsignedBigInteger('principal_user_id');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamps();

            $table->index(['acting_user_id', 'revoked_at'], 'acting_assign_actor_idx');
            $table->index(['principal_user_id', 'revoked_at'], 'acting_assign_principal_idx');

            $table->foreign('acting_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('principal_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('revoked_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acting_assignments');
    }
};
