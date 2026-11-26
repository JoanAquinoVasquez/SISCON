<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_coordinadores', function (Blueprint $table) {
            $table->decimal('importe', 10, 2)->nullable()->change();
            $table->json('detalle_cursos')->nullable();
            $table->boolean('es_excepcional')->default(false);
            $table->string('estado')->default('pendiente');
        });

        Schema::table('expedientes', function (Blueprint $table) {
            $table->foreignId('pago_coordinador_id')->nullable()->after('pago_docente_id')
                ->constrained('pagos_coordinadores')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expedientes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pago_coordinador_id');
        });

        Schema::table('pagos_coordinadores', function (Blueprint $table) {
            $table->dropColumn(['detalle_cursos', 'es_excepcional', 'estado']);
            $table->decimal('importe', 10, 2)->nullable(false)->change();
        });
    }
};
