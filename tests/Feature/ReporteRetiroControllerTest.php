<?php

namespace Tests\Feature;

use App\Models\EventoRetiroConfig;
use App\Models\RetiroSitio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Reporte de entregas en sitio para el organizador (23/09/2026) — ver
 * plan/memoria del proyecto. Link firmado, sin login.
 */
class ReporteRetiroControllerTest extends TestCase
{
    use RefreshDatabase;

    private function crearEvento(): EventoRetiroConfig
    {
        return EventoRetiroConfig::create([
            'evento_id' => 90020, 'evento_nombre' => 'Corporates Games 5K 2026 v2',
            'csv_url' => 'https://api.inscrito.net/organizador/evento/90020/participantes.csv',
        ]);
    }

    private function crearRetiro(int $eventoId, string $estado, array $overrides = []): RetiroSitio
    {
        return RetiroSitio::create(array_merge([
            'evento_id' => $eventoId, 'documento' => (string) rand(1000000, 9999999),
            'nombre' => 'Ana', 'apellido' => 'Prueba', 'categoria' => '5K', 'estado' => $estado,
        ], $overrides));
    }

    public function test_sin_firma_valida_da_403(): void
    {
        $evento = $this->crearEvento();

        $this->get("/retiro/{$evento->evento_id}/reporte")->assertForbidden();
    }

    public function test_con_firma_valida_muestra_el_resumen_correcto(): void
    {
        $evento = $this->crearEvento();
        $this->crearRetiro(90020, 'entregado');
        $this->crearRetiro(90020, 'entregado');
        $this->crearRetiro(90020, 'pendiente');

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $response = $this->get($url)->assertOk();

        $response->assertSeeText('3'); // total
        $response->assertSeeText('2'); // entregados
        $response->assertSeeText('1'); // pendientes
        $response->assertSeeText('67%'); // 2/3 redondeado
    }

    public function test_filtra_por_estado(): void
    {
        $evento = $this->crearEvento();
        $this->crearRetiro(90020, 'entregado', ['nombre' => 'Carlos', 'apellido' => 'Entregado']);
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Maria', 'apellido' => 'Pendiente']);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $response = $this->get($url . '&estado=entregado')->assertOk();

        $response->assertSeeText('Carlos');
        $response->assertDontSeeText('Maria');
    }

    public function test_evento_de_otro_no_se_mezcla(): void
    {
        $this->crearEvento();
        EventoRetiroConfig::create(['evento_id' => 99999, 'evento_nombre' => 'Otro evento', 'csv_url' => 'https://x.test/x.csv']);
        $this->crearRetiro(90020, 'entregado');
        $this->crearRetiro(99999, 'entregado');
        $this->crearRetiro(99999, 'entregado');

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $response = $this->get($url)->assertOk();

        $response->assertSeeText('1'); // total, solo del evento 90020
    }

    public function test_csv_trae_las_columnas_esperadas(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'entregado', [
            'nombre' => 'Ana', 'apellido' => 'Gomez', 'documento' => '12345',
            'numero_corredor' => '101', 'chip' => 'CHIP101',
            'entregado_por' => 'Staff 1', 'entregado_at' => now(),
        ]);

        $url = URL::signedRoute('retiro.reporte.csv', ['evento' => 90020]);
        $csv = str_replace("\xEF\xBB\xBF", '', $this->get($url)->assertOk()->getContent());
        $header = str_getcsv(explode("\n", trim($csv))[0]);

        $this->assertSame(['Nombre', 'Apellido', 'Documento', 'N° corredor', 'Chip', 'Categoría', 'Talla polera', 'Souvenirs', 'Tallas souvenirs', 'Estado', 'Entregado por', 'Entregado el'], $header);
        $this->assertStringContainsString('Ana,Gomez,12345,101,CHIP101', $csv);
    }

    /**
     * Buscador por número/chip/nombre/CI (23/09/2026) — pedido del usuario.
     */
    public function test_buscador_por_numero_corredor(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Carlos', 'apellido' => 'Conbib', 'numero_corredor' => '1234']);
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Maria', 'apellido' => 'Sinbib', 'numero_corredor' => '5678']);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $response = $this->get($url . '&q=1234')->assertOk();

        $response->assertSeeText('Carlos');
        $response->assertDontSeeText('Maria');
    }

    public function test_buscador_por_chip(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Carlos', 'apellido' => 'Conchip', 'chip' => 'CHIP-999']);
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Maria', 'apellido' => 'Sinchip', 'chip' => 'CHIP-111']);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $response = $this->get($url . '&q=CHIP-999')->assertOk();

        $response->assertSeeText('Carlos');
        $response->assertDontSeeText('Maria');
    }

    public function test_buscador_por_nombre_y_documento(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Carlos', 'apellido' => 'Fernandez', 'documento' => '9019450']);
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Maria', 'apellido' => 'Lopez', 'documento' => '1112223']);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);

        $this->get($url . '&q=Fernandez')->assertOk()->assertSeeText('Carlos')->assertDontSeeText('Maria');
        $this->get($url . '&q=9019450')->assertOk()->assertSeeText('Carlos')->assertDontSeeText('Maria');
    }

    /**
     * Tallas del croptop (y cualquier souvenir con talla) — 11/12/2026.
     */
    public function test_souvenirs_con_talla_se_cuentan_por_talla(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'pendiente', ['talla' => 'M', 'souvenirs' => 'Polera, Croptop (Solo Damas)', 'tallas_souvenirs' => 'Polera: M, Croptop (Solo Damas): s']);
        $this->crearRetiro(90020, 'entregado', ['souvenirs' => 'Croptop (Solo Damas)', 'tallas_souvenirs' => 'Croptop (Solo Damas): S']);
        $this->crearRetiro(90020, 'pendiente', ['souvenirs' => 'Croptop (Solo Damas)', 'tallas_souvenirs' => 'Croptop (Solo Damas): XS']);
        $this->crearRetiro(90020, 'pendiente', ['souvenirs' => 'Croptop (Solo Damas), Croptop (Solo Damas), Gorra', 'tallas_souvenirs' => 'Croptop (Solo Damas): L, Croptop (Solo Damas): S']);
        // Sincronizado antes de que ApiRestEvent mandara las tallas: solo por nombre.
        $this->crearRetiro(90020, 'pendiente', ['souvenirs' => 'Croptop (Solo Damas)']);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $souvenirs = $this->get($url)->assertOk()->assertSeeText('Croptop (Solo Damas) — XS')->viewData('inventario')['souvenirs'];

        $this->assertSame([
            'Croptop (Solo Damas) — XS', 'Croptop (Solo Damas) — S', 'Croptop (Solo Damas) — L', 'Croptop (Solo Damas)',
            'Gorra', 'Polera — M',
        ], array_keys($souvenirs));
        $this->assertSame(['total' => 3, 'entregados' => 1, 'pendientes' => 2], $souvenirs['Croptop (Solo Damas) — S']);
        $this->assertSame(['total' => 1, 'entregados' => 0, 'pendientes' => 1], $souvenirs['Croptop (Solo Damas) — L']);
        $this->assertSame(['total' => 1, 'entregados' => 0, 'pendientes' => 1], $souvenirs['Croptop (Solo Damas)']);
    }

    /**
     * Poleras y souvenirs que faltan entregar (11/12/2026) — pedido del usuario.
     */
    public function test_muestra_poleras_y_souvenirs_que_faltan_entregar(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'pendiente', ['talla' => 'M', 'souvenirs' => 'Polera, Gorra']);
        $this->crearRetiro(90020, 'pendiente', ['talla' => 'm', 'souvenirs' => 'Polera']);
        $this->crearRetiro(90020, 'entregado', ['talla' => 'M', 'souvenirs' => 'Polera, Gorra']);
        $this->crearRetiro(90020, 'pendiente', ['talla' => 'XL', 'souvenirs' => 'Medalla']);
        $this->crearRetiro(90020, 'pendiente', ['talla' => 'No shirt', 'souvenirs' => null]);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $inventario = $this->get($url)->assertOk()->assertSeeText('Material por entregar')->viewData('inventario');

        $this->assertSame(['M', 'XL'], array_keys($inventario['poleras'])); // 'No shirt' no cuenta, 'm' se une a 'M'
        $this->assertSame(['total' => 3, 'entregados' => 1, 'pendientes' => 2], $inventario['poleras']['M']);
        $this->assertSame(['total' => 1, 'entregados' => 0, 'pendientes' => 1], $inventario['poleras']['XL']);
        $this->assertSame(['total' => 2, 'entregados' => 1, 'pendientes' => 1], $inventario['souvenirs']['Gorra']);
        $this->assertSame(['total' => 1, 'entregados' => 0, 'pendientes' => 1], $inventario['souvenirs']['Medalla']);
        $this->assertSame(['total' => 3, 'entregados' => 1, 'pendientes' => 2], $inventario['souvenirs']['Polera']);
    }

    public function test_el_inventario_no_depende_del_filtro_ni_mezcla_eventos(): void
    {
        $this->crearEvento();
        EventoRetiroConfig::create(['evento_id' => 99999, 'evento_nombre' => 'Otro evento', 'csv_url' => 'https://x.test/x.csv']);
        $this->crearRetiro(90020, 'pendiente', ['talla' => 'S']);
        $this->crearRetiro(90020, 'entregado', ['talla' => 'S']);
        $this->crearRetiro(99999, 'pendiente', ['talla' => 'S']);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $inventario = $this->get($url.'&estado=entregado')->assertOk()->viewData('inventario');

        $this->assertSame(['total' => 2, 'entregados' => 1, 'pendientes' => 1], $inventario['poleras']['S']);
    }

    public function test_tallas_ordenadas_por_tamano(): void
    {
        $this->crearEvento();
        foreach (['XL', 'S', 'XXL', 'M', 'XS', 'L', 'Unica'] as $talla) {
            $this->crearRetiro(90020, 'pendiente', ['talla' => $talla]);
        }

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $inventario = $this->get($url)->assertOk()->viewData('inventario');

        $this->assertSame(['XS', 'S', 'M', 'L', 'XL', 'XXL', 'UNICA'], array_keys($inventario['poleras']));
    }

    public function test_csv_de_material_pendiente(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'pendiente', ['talla' => 'M', 'souvenirs' => 'Gorra']);
        $this->crearRetiro(90020, 'entregado', ['talla' => 'M', 'souvenirs' => 'Gorra']);

        $this->get('/retiro/90020/reporte-inventario.csv')->assertForbidden();

        $url = URL::signedRoute('retiro.reporte.inventario.csv', ['evento' => 90020]);
        $csv = str_replace("\xEF\xBB\xBF", '', $this->get($url)->assertOk()->getContent());
        $lineas = array_map('str_getcsv', explode("\n", trim($csv)));

        $this->assertSame(['Tipo', 'Ítem', 'Total', 'Entregados', 'Pendientes'], $lineas[0]);
        $this->assertSame(['Polera', 'M', '2', '1', '1'], $lineas[1]);
        $this->assertSame(['Souvenir', 'Gorra', '2', '1', '1'], $lineas[2]);
    }

    public function test_buscador_se_combina_con_filtro_de_estado(): void
    {
        $this->crearEvento();
        $this->crearRetiro(90020, 'entregado', ['nombre' => 'Carlos', 'apellido' => 'Entregado', 'numero_corredor' => '1234']);
        $this->crearRetiro(90020, 'pendiente', ['nombre' => 'Carla', 'apellido' => 'Pendiente', 'numero_corredor' => '1234']);

        $url = URL::signedRoute('retiro.reporte', ['evento' => 90020]);
        $response = $this->get($url . '&q=1234&estado=entregado')->assertOk();

        $response->assertSeeText('Carlos');
        $response->assertDontSeeText('Carla');
    }
}
