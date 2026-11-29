<?php

namespace Tests\Feature\Dss;

use App\Models\User;
use App\Services\Dss\EtlService;
use App\Services\TopsisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ConRoles;
use Tests\TestCase;

/**
 * Módulo DSS (Proyecto Integrador DSTD): filtros de la pantalla de priorización.
 *
 * Con datos del ETL, los filtros deben usar los valores del ETL: la colonia imputada
 * (regla 6) y los días pendientes calculados en la ejecución.
 */
class FiltrosTest extends TestCase
{
    use RefreshDatabase;
    use ConRoles;

    private int $municipioId;

    private int $userId;

    private int $centroId;

    private int $reformaId;

    /** @var array<string,int> folio => id */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $estadoId = DB::table('estados')->insertGetId(['clave_inegi' => '20', 'nombre' => 'Oaxaca', 'abreviatura' => 'OAX']);
        $this->municipioId = DB::table('municipios')->insertGetId(['clave_inegi' => '20067', 'estado_id' => $estadoId, 'nombre' => 'Oaxaca de Juárez']);
        $this->centroId = DB::table('colonias')->insertGetId(['municipio_id' => $this->municipioId, 'nombre' => 'Centro Histórico', 'cp' => '68000']);
        $this->reformaId = DB::table('colonias')->insertGetId(['municipio_id' => $this->municipioId, 'nombre' => 'Reforma', 'cp' => '68050']);
        $this->userId = User::factory()->create()->id;

        // A y D en Centro; C en Reforma; B sin colonia, a ~100 m de C → el ETL le imputa Reforma
        $this->crear('F-A', $this->centroId, 'pendiente', 'alta', 10, 17.0400, ['nombre_via' => 'Calle Morelos', 'numero_exterior' => '210']);
        $this->crear('F-B', null, 'validado', 'media', 30, 17.0809);
        $this->crear('F-C', $this->reformaId, 'asignado', 'baja', 40, 17.0800);
        $this->crear('F-D', $this->centroId, 'en_proceso', 'media', 5, 17.0600);

        app(EtlService::class)->ejecutar();
    }

    private function crear(string $folio, ?int $coloniaId, string $estado, string $sev, int $dias, float $lat, array $extra = []): void
    {
        $id = DB::table('reportes')->insertGetId(array_merge([
            'folio' => $folio, 'ciudadano_id' => $this->userId, 'municipio_id' => $this->municipioId,
            'colonia_id' => $coloniaId, 'tipo_via' => 'calle_secundaria', 'nombre_via' => 'Vía '.$folio,
            'latitud' => $lat, 'longitud' => -96.7200, 'estado' => $estado, 'prioridad' => 'media',
            'score_prioridad' => 50, 'fecha_reporte' => now()->subDays($dias),
            'created_at' => now()->subDays($dias), 'updated_at' => now()->subDays($dias),
        ], $extra));

        DB::table('reporte_ai_analisis')->insert([
            'reporte_id' => $id, 'confianza' => 90, 'severidad_ia' => $sev, 'area_estimada_m2' => 0.5,
            'es_bache' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->ids[$folio] = $id;
    }

    private function folios(array $filtros): array
    {
        $folios = array_column(app(TopsisService::class)->rankear($filtros), 'folio');
        sort($folios);

        return $folios;
    }

    // ── Un test por filtro ────────────────────────────────────────────────────

    public function test_filtro_colonia_por_nombre_incluye_la_colonia_imputada(): void
    {
        $this->assertSame(['F-B', 'F-C'], $this->folios(['colonia' => 'Reforma']));
        $this->assertSame(['F-A', 'F-D'], $this->folios(['colonia' => 'Centro']));
    }

    public function test_filtro_colonia_id_incluye_la_colonia_imputada(): void
    {
        $this->assertSame(['F-B', 'F-C'], $this->folios(['colonia_id' => $this->reformaId]));
    }

    public function test_lista_de_colonias_del_filtro_sale_de_los_datos_del_etl(): void
    {
        $this->assertSame(['Centro Histórico', 'Reforma'], app(TopsisService::class)->coloniasDisponibles());
    }

    public function test_filtro_estado_y_valores_del_select(): void
    {
        $this->assertSame(['F-B'], $this->folios(['estado' => 'validado']));

        // Los valores del select de la pantalla coinciden con el enum de la BD
        $this->actuarComo('autoridad', $this->userId);
        foreach (['pendiente' => 'F-A', 'validado' => 'F-B', 'asignado' => 'F-C', 'en_proceso' => 'F-D'] as $estado => $folio) {
            $res = $this->getJson("/api/analisis/topsis?estado={$estado}")->assertOk();
            $this->assertSame([$folio], array_column($res->json('ranking'), 'folio'), $estado);
        }
        $this->getJson('/api/analisis/topsis?estado=resuelto')->assertStatus(422);
    }

    public function test_filtro_severidad(): void
    {
        $this->assertSame(['F-A'], $this->folios(['severidad' => 'alta']));
        $this->assertSame(['F-B', 'F-D'], $this->folios(['severidad' => 'media']));
    }

    public function test_filtro_dias_minimos_usa_los_dias_del_etl(): void
    {
        // Pasan 7 días desde el ETL: F-A ya tiene 17 días reales, pero el ETL registró 10
        $this->travel(7)->days();

        $ranking = collect(app(TopsisService::class)->rankear(['dias_min' => 12]))->keyBy('folio');

        $this->assertSame(['F-B', 'F-C'], $ranking->keys()->sort()->values()->all());
        $this->assertSame(30, $ranking['F-B']['criterios']['dias_pendiente']);   // el valor que ve el usuario
    }

    public function test_filtro_busqueda_por_folio_numero_exterior_y_colonia_imputada(): void
    {
        $this->assertSame(['F-C'], $this->folios(['buscar' => 'F-C']));
        $this->assertSame(['F-A'], $this->folios(['buscar' => '210']));             // numero_exterior
        $this->assertSame(['F-A'], $this->folios(['buscar' => 'Morelos']));         // nombre_via
        $this->assertSame(['F-B', 'F-C'], $this->folios(['buscar' => 'Reforma']));  // incluye la imputada
    }

    // ── Efecto de los filtros en el score, indicadores y presupuesto ──────────

    public function test_los_filtros_se_aplican_antes_de_normalizar(): void
    {
        $sinFiltro = collect(app(TopsisService::class)->rankear())->keyBy('folio');
        $conFiltro = collect(app(TopsisService::class)->rankear(['colonia' => 'Reforma']))->keyBy('folio');

        // Mismo bache, distinto score: con el filtro solo se compara contra los de Reforma
        $this->assertNotEquals($sinFiltro['F-C']['topsis_score'], $conFiltro['F-C']['topsis_score']);
        $this->assertSame(4, $sinFiltro->count());
        $this->assertSame(2, $conFiltro->count());
    }

    public function test_meta_mostrando_n_de_m_y_presupuesto_sobre_los_filtrados(): void
    {
        $this->actuarComo('autoridad', $this->userId);

        $res = $this->getJson('/api/analisis/topsis?colonia=Reforma&presupuesto=1000000')->assertOk();

        $this->assertSame(2, $res->json('meta.total'));
        $this->assertSame(4, $res->json('meta.total_con_sustento'));
        $this->assertTrue($res->json('meta.filtros_aplicados'));
        // El presupuesto se reparte solo entre los reportes filtrados
        $this->assertSame(2, $res->json('meta.num_recomendados') + $res->json('meta.num_en_espera'));
        $cubiertos = collect($res->json('indicadores'))->firstWhere('clave', 'baches_cubiertos');
        $this->assertSame(2, $cubiertos['detalle']['total']);
    }
}
