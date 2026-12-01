<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Demanda no atendida: un cliente quiso contratar en una fecha en la que el músico (o algún integrante) estaba ocupado.
        Schema::create('solicitudes_perdidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('servicio_id')->constrained('servicios')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tipo_evento_id')->nullable()->constrained('tipos_evento')->nullOnDelete();
            $table->date('fecha_evento');
            $table->time('hora_inicio');
            $table->decimal('horas', 4, 1);
            $table->decimal('monto_estimado', 10, 2);
            // Qué ocupaba la agenda: otra contratación (y cuál) o un bloqueo manual del músico.
            $table->string('motivo', 20);
            $table->foreignId('ocupado_por_contratacion_id')->nullable()->constrained('contrataciones')->nullOnDelete();
            $table->timestamps();
            $table->index(['servicio_id', 'fecha_evento']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_perdidas');
    }
};
