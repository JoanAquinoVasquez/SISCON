<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardEstadosTest extends TestCase
{
    public function test_consolidated_states_count_each_record_once_and_include_unlinked_records(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE pagos_docentes (id INTEGER PRIMARY KEY, estado TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE devoluciones (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE expedientes (id INTEGER PRIMARY KEY, pago_docente_id INTEGER, devolucion_id INTEGER, estado TEXT, deleted_at TEXT)');
        DB::table('pagos_docentes')->insert([
            ['id' => 1, 'estado' => null, 'deleted_at' => null],
            ['id' => 2, 'estado' => 'sin_efecto', 'deleted_at' => null],
            ['id' => 3, 'estado' => 'completado', 'deleted_at' => '2026-01-01'],
        ]);
        DB::table('devoluciones')->insert([['id' => 1, 'deleted_at' => null], ['id' => 2, 'deleted_at' => null]]);
        DB::table('expedientes')->insert([
            ['id' => 1, 'pago_docente_id' => 1, 'devolucion_id' => null, 'estado' => 'en_proceso', 'deleted_at' => null],
            ['id' => 2, 'pago_docente_id' => 1, 'devolucion_id' => null, 'estado' => 'completado', 'deleted_at' => null],
            ['id' => 3, 'pago_docente_id' => null, 'devolucion_id' => 1, 'estado' => 'completado', 'deleted_at' => null],
            ['id' => 4, 'pago_docente_id' => 2, 'devolucion_id' => 2, 'estado' => 'rechazado', 'deleted_at' => '2026-01-01'],
        ]);

        $method = new \ReflectionMethod(DashboardController::class, 'estadosConsolidados');
        $controller = new DashboardController();
        $this->assertEquals(['en_proceso' => 1, 'sin_efecto' => 1], $method->invoke($controller, 'pagos_docentes', 'pago_docente_id', true));
        $this->assertEquals(['completado' => 1, 'pendiente' => 1], $method->invoke($controller, 'devoluciones', 'devolucion_id'));
    }
}
