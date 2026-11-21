<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->string('estado')->nullable()->after('periodo');
            $table->text('motivo_sin_efecto')->nullable()->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->dropColumn(['estado', 'motivo_sin_efecto']);
        });
    }
};
