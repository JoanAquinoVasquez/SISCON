<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('expedientes', function (Blueprint $table) {
            $table->string('alumno_nombre_completo')->nullable();
            $table->string('numero_recibo_pago')->nullable();
        });

        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->string('alumno_nombre_completo')->nullable();
            $table->string('numero_recibo_pago')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('expedientes', function (Blueprint $table) {
            $table->dropColumn(['alumno_nombre_completo', 'numero_recibo_pago']);
        });

        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->dropColumn(['alumno_nombre_completo', 'numero_recibo_pago']);
        });
    }
};
