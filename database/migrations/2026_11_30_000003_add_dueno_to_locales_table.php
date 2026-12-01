<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Contacto del dueño o administrador del local: el músico lo usa para ofrecerse a tocar.
        Schema::table('locales', function (Blueprint $table) {
            $table->string('dueno_nombre', 150)->nullable()->after('capacidad');
            $table->string('dueno_telefono', 20)->nullable()->after('dueno_nombre');
            $table->string('dueno_email', 150)->nullable()->after('dueno_telefono');
        });
    }

    public function down(): void
    {
        Schema::table('locales', function (Blueprint $table) {
            $table->dropColumn(['dueno_nombre', 'dueno_telefono', 'dueno_email']);
        });
    }
};
