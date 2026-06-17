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
            $id = $table->id();
            $table->string('specie')->nullable(); // Especie
            $table->integer('width');            // Ancho copa/tronco

            // Dato PostGIS (coordenadas exactas)
            $table->magellanPoint('location', 4326);

            // Dato H3 (para búsquedas rápidas) - Usamos string o bigint
            $table->string('h3_index_res8')->index();

            $table->timestamps();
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
