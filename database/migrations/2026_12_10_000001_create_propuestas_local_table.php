<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cuenta del dueño del local: con ella recibe propuestas de músicos y contrata servicios.
        Schema::table('locales', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('ciudad_id')->constrained('users')->nullOnDelete();
        });

        // El músico propone tocar en un local; el dueño la acepta (se crea la contratación) o la rechaza.
        Schema::create('propuestas_local', function (Blueprint $table) {
            $table->id();
            $table->foreignId('local_id')->constrained('locales')->cascadeOnDelete();
            $table->foreignId('musico_id')->constrained('musicos')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios')->cascadeOnDelete();
            $table->foreignId('tipo_evento_id')->constrained('tipos_evento');
            $table->date('fecha_evento');
            $table->string('hora_inicio', 5);
            $table->decimal('horas', 4, 1);
            $table->text('mensaje')->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->string('respuesta', 255)->nullable();
            $table->foreignId('contratacion_id')->nullable()->constrained('contrataciones')->nullOnDelete();
            $table->timestamp('respondida_en')->nullable();
            $table->timestamps();
            $table->index(['local_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('propuestas_local');
        Schema::table('locales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
