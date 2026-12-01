<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Locales donde se puede tocar (bares, peñas, hoteles, salones...). Los registra el administrador.
        Schema::create('locales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ciudad_id')->constrained('ciudades');
            $table->string('nombre', 150);
            $table->string('tipo', 40);
            $table->string('direccion', 255);
            $table->unsignedInteger('capacidad')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['ciudad_id', 'nombre']);
        });

        // Cada contratación puede indicar el local donde se tocó (opcional: también hay eventos en casas, etc.).
        Schema::table('contrataciones', function (Blueprint $table) {
            $table->foreignId('local_id')->nullable()->after('ciudad_id')->constrained('locales')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contrataciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('local_id');
        });
        Schema::dropIfExists('locales');
    }
};
