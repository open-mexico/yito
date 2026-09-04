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
        Schema::create('trees', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('specie')->nullable();
            $table->integer('trunk_width');                 // Trunk diameter in cm
            $table->float('height')->nullable();            // Height in meters
            $table->string('status')->default('healthy');   // healthy, pruned, cut_down, dead

            // PostGIS geometry (precise coordinates, SRID 4326)
            // magellanPoint() only works on PostgreSQL; text fallback for SQLite
            if (config('database.default') === 'pgsql') {
                $table->magellanPoint('location', 4326);
            } else {
                $table->text('location'); // SQLite stores geometry as text (WKT/GeoJSON)
            }

            // H3 index for fast spatial queries
            $table->string('h3_index_8')->index();

            $table->timestamps();

            // Additional Indexing for Scalability
            $table->index(['user_id', 'created_at']);
            $table->index('specie');
            if (config('database.default') === 'pgsql') {
                $table->spatialIndex('location');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trees');
    }
};
