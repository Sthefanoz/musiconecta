<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Instrumentos que toca cada músico, con su nivel y años de experiencia. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instrumentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('musico_id')->constrained('musicos')->cascadeOnDelete();
            $table->string('nombre', 60);
            $table->string('nivel', 20);
            $table->unsignedTinyInteger('anios')->default(0);
            $table->timestamps();
            $table->unique(['musico_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instrumentos');
    }
};
