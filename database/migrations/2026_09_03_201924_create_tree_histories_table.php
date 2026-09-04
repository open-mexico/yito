<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tree_histories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tree_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('action_type');
            $table->text('notes')->nullable();
            $table->date('date');

            $table->timestamp('created_at')->nullable();

            // Composite index for fast querying of a tree's history timeline
            $table->index(['tree_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tree_histories');
    }
};
