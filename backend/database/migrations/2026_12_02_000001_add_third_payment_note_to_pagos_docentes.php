<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->string('nota_pago_3')->nullable();
            $table->date('fecha_nota_pago_3')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->dropColumn(['nota_pago_3', 'fecha_nota_pago_3']);
        });
    }
};
