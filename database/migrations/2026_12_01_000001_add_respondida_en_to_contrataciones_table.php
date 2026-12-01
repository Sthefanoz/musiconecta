<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Momento en que el músico aceptó o rechazó la solicitud (created_at = cuándo la envió el cliente).
        // Permite medir el tiempo de respuesta en la comparativa "Tasa de aceptación".
        Schema::table('contrataciones', function (Blueprint $table) {
            $table->dateTime('respondida_en')->nullable()->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('contrataciones', function (Blueprint $table) {
            $table->dropColumn('respondida_en');
        });
    }
};
