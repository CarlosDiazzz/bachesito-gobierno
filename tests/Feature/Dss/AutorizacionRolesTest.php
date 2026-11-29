<?php

namespace Tests\Feature\Dss;

use App\Services\AiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConRoles;
use Tests\TestCase;

/**
 * Módulo DSS (Proyecto Integrador DSTD): las rutas de la pantalla de Priorización solo
 * las pueden usar los roles de gobierno que la ven en el frontend (supervisor y autoridad).
 */
class AutorizacionRolesTest extends TestCase
{
    use ConRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // La recomendación IA nunca llama a OpenAI en los tests
        $this->mock(AiService::class, function (MockInterface $mock) {
            $mock->shouldReceive('generarRecomendacion')->andReturn(['resumen' => 'simulado']);
        });
    }

    public static function rutas(): array
    {
        return [
            'topsis' => ['GET', '/api/analisis/topsis', []],
            'ia-recomendacion' => ['POST', '/api/analisis/ia-recomendacion', ['ranking' => [['rank' => 1, 'folio' => 'X']], 'zonas' => []]],
            'etl ultima' => ['GET', '/api/dss/etl/ultima', []],
            'etl anomalias' => ['GET', '/api/dss/etl/anomalias', []],
            'etl ejecutar' => ['POST', '/api/dss/etl/ejecutar', []],
        ];
    }

    public static function casos(): array
    {
        $casos = [];
        foreach (self::rutas() as $nombre => [$metodo, $uri, $cuerpo]) {
            foreach (['supervisor' => 200, 'autoridad' => 200, 'ciudadano' => 403, 'reparador' => 403, null => 401] as $rol => $esperado) {
                $casos[$nombre.' · '.($rol ?: 'sin sesión')] = [$metodo, $uri, $cuerpo, $rol ?: null, $esperado];
            }
        }

        return $casos;
    }

    #[DataProvider('casos')]
    public function test_acceso_por_rol(string $metodo, string $uri, array $cuerpo, ?string $rol, int $esperado): void
    {
        if ($rol) {
            $this->actuarComo($rol);
        }

        $this->json($metodo, $uri, $cuerpo)->assertStatus($esperado);
    }

    public function test_un_usuario_con_varios_roles_entra_si_alguno_esta_permitido(): void
    {
        $user = $this->actuarComo('ciudadano');
        $this->asignarRol($user->id, 'supervisor');

        $this->getJson('/api/analisis/topsis')->assertOk();
    }

    public function test_el_excel_sigue_recibiendo_los_datos_que_usa(): void
    {
        // El Excel se arma en el navegador con estas dos respuestas (topsis y anomalías)
        $this->actuarComo('supervisor');

        $this->getJson('/api/analisis/topsis?escenario=equilibrado')
            ->assertOk()
            ->assertJsonStructure(['ranking', 'sin_sustento', 'indicadores', 'meta' => ['pesos_porcentaje', 'parametros_costo', 'escenarios']]);
        $this->getJson('/api/dss/etl/anomalias?per_page=100')->assertOk()->assertJsonStructure(['data', 'last_page']);
    }
}
