<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Personas que asistieron a la tocada. Lo registra el músico al marcarla como realizada
        // (solo si fue en un local registrado) y no puede superar la capacidad del local.
        Schema::table('contrataciones', function (Blueprint $table) {
            $table->unsignedInteger('asistentes')->nullable()->after('local_id');
        });
    }

    public function down(): void
    {
        Schema::table('contrataciones', function (Blueprint $table) {
            $table->dropColumn('asistentes');
        });
    }
};
