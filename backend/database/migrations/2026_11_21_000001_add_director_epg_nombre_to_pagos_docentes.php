<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->string('director_epg_nombre')->nullable()->after('director_nombre');
        });

        // Los pagos ya registrados pertenecen al periodo del director anterior.
        DB::table('pagos_docentes')->update([
            'director_epg_nombre' => 'Dr. Leandro Agapito Aznarán Castillo',
        ]);
    }

    public function down(): void
    {
        Schema::table('pagos_docentes', function (Blueprint $table) {
            $table->dropColumn('director_epg_nombre');
        });
    }
};
