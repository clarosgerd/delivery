<?php

namespace App\Http\Controllers;

use App\Models\EventoRetiroConfig;
use App\Models\RetiroSitio;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Reporte de entregas en sitio para el organizador (23/09/2026) — link
 * firmado, sin login. Distinto del dashboard de delivery de ApiRestEvent
 * (`DeliveryController`, ese es solo para envío a domicilio por courier,
 * `participantes.quiere_delivery=true`) — acá se reporta el estado real
 * del POS de retiro en sitio (`retiros_sitio.estado`), que nunca se
 * sincroniza de vuelta hacia ApiRestEvent. Mismo criterio de link firmado
 * que el resto de reportes para organizadores en el ecosistema (ver
 * ApiRestEvent/app/Http/Controllers/DeliveryController.php).
 */
class ReporteRetiroController extends Controller
{
    public function show(Request $request, EventoRetiroConfig $evento)
    {
        [$estado, $q, $retiros] = $this->filtrar($request, $evento);

        return view('reporte.retiro', [
            'evento' => $evento,
            'estadoSeleccionado' => $estado,
            'qSeleccionado' => $q,
            'retiros' => $retiros,
            'resumen' => $this->resumen($evento),
            'inventario' => $this->inventario($evento),
            'inventarioCsvUrl' => URL::signedRoute('retiro.reporte.inventario.csv', ['evento' => $evento->evento_id]),
            // Link con su propia firma — no se puede armar reemplazando texto
            // en la URL de la página (cada ruta firma su propio path).
            'csvUrl' => URL::signedRoute('retiro.reporte.csv', array_filter([
                'evento' => $evento->evento_id,
                'estado' => $estado !== '' ? $estado : null,
                'q' => $q !== '' ? $q : null,
            ])),
        ]);
    }

    /**
     * Firma cubre solo `evento` — `estado`/`q` viajan sin firmar, mismo
     * patrón "ignorar filtros" que ya usa DeliveryController::exportCsv()
     * en ApiRestEvent.
     */
    public function exportCsv(Request $request, EventoRetiroConfig $evento): Response
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['estado', 'q']), 403);

        [, , $retiros] = $this->filtrar($request, $evento, saltarFirma: true);

        $handle = fopen('php://temp', 'w+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Nombre', 'Apellido', 'Documento', 'N° corredor', 'Chip', 'Categoría', 'Talla polera', 'Souvenirs', 'Tallas souvenirs', 'Estado', 'Entregado por', 'Entregado el']);
        foreach ($retiros as $r) {
            fputcsv($handle, [
                $r->nombre,
                $r->apellido,
                $r->documento,
                $r->numero_corredor,
                $r->chip,
                $r->categoria,
                self::tallaPolera($r->talla),
                $r->souvenirs,
                $r->tallas_souvenirs,
                $r->estado,
                $r->entregado_por,
                optional($r->entregado_at)->format('Y-m-d H:i'),
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="entregas-sitio-evento-'.$evento->evento_id.'.csv"',
        ]);
    }

    /**
     * Cuántas poleras (por talla) y souvenirs (por ítem) faltan entregar
     * (11/12/2026) — pedido del usuario: el reporte contaba personas, pero
     * no cuánto material físico queda por entregar. Misma firma que el
     * reporte, solo cubre `evento`.
     */
    public function exportInventarioCsv(Request $request, EventoRetiroConfig $evento): Response
    {
        abort_unless($request->hasValidSignature(), 403);

        $inventario = $this->inventario($evento);

        $handle = fopen('php://temp', 'w+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Tipo', 'Ítem', 'Total', 'Entregados', 'Pendientes']);
        foreach (['poleras' => 'Polera', 'souvenirs' => 'Souvenir'] as $clave => $tipo) {
            foreach ($inventario[$clave] as $item => $c) {
                fputcsv($handle, [$tipo, $item, $c['total'], $c['entregados'], $c['pendientes']]);
            }
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="pendientes-poleras-souvenirs-evento-'.$evento->evento_id.'.csv"',
        ]);
    }

    /**
     * Conteo por talla de polera y por souvenir, separado en entregados y
     * pendientes. `talla` viene de TallaPoleraData en ApiRestEvent (puede
     * traer el sentinel legacy 'No shirt' = no lleva polera); `souvenirs`
     * son los nombres separados por ", " (columna "Souvenirs" del CSV del
     * organizador). Un ítem que es la polera también aparece en souvenirs
     * con su nombre. Si el sync trajo `tallas_souvenirs` (11/12/2026), cada
     * souvenir con talla se cuenta como "Nombre — Talla" (ej. el croptop por
     * talla); sin ese dato se cuenta solo por nombre, como antes.
     *
     * @return array{poleras: array<string, array{total: int, entregados: int, pendientes: int}>, souvenirs: array<string, array{total: int, entregados: int, pendientes: int}>}
     */
    private function inventario(EventoRetiroConfig $evento): array
    {
        $poleras = [];
        $souvenirs = [];

        $sumar = function (array &$tabla, string $item, bool $entregado): void {
            $tabla[$item] ??= ['total' => 0, 'entregados' => 0, 'pendientes' => 0];
            $tabla[$item]['total']++;
            $tabla[$item][$entregado ? 'entregados' : 'pendientes']++;
        };

        RetiroSitio::where('evento_id', $evento->evento_id)
            ->select(['talla', 'souvenirs', 'tallas_souvenirs', 'estado'])
            ->cursor()
            ->each(function (RetiroSitio $r) use (&$poleras, &$souvenirs, $sumar) {
                $entregado = $r->estado === 'entregado';

                $talla = self::tallaPolera($r->talla);
                if ($talla !== null) {
                    $sumar($poleras, $talla, $entregado);
                }

                $tallas = self::tallasPorSouvenir($r->tallas_souvenirs);
                foreach (preg_split('/\s*,\s*/', (string) $r->souvenirs, -1, PREG_SPLIT_NO_EMPTY) as $souvenir) {
                    // Cada talla se usa una sola vez: si alguien lleva 2
                    // croptops de tallas distintas, cuenta uno de cada una.
                    $tallaSouvenir = isset($tallas[$souvenir]) ? array_shift($tallas[$souvenir]) : null;
                    $sumar($souvenirs, $tallaSouvenir !== null ? $souvenir.self::SEPARADOR_TALLA.$tallaSouvenir : $souvenir, $entregado);
                }
            });

        uksort($poleras, [self::class, 'compararTallas']);
        uksort($souvenirs, function (string $a, string $b): int {
            [$nombreA, $tallaA] = array_pad(explode(self::SEPARADOR_TALLA, $a, 2), 2, '');
            [$nombreB, $tallaB] = array_pad(explode(self::SEPARADOR_TALLA, $b, 2), 2, '');

            return strnatcasecmp($nombreA, $nombreB) ?: self::compararTallas($tallaA, $tallaB);
        });

        return ['poleras' => $poleras, 'souvenirs' => $souvenirs];
    }

    private const SEPARADOR_TALLA = ' — ';

    /**
     * "Polera: M, Croptop (Solo Damas): S" → ['Polera' => ['M'], 'Croptop (Solo Damas)' => ['S']].
     * Corta en el ÚLTIMO ": " de cada parte, por si el nombre trae ":".
     *
     * @return array<string, list<string>>
     */
    private static function tallasPorSouvenir(?string $tallasSouvenirs): array
    {
        $tallas = [];
        foreach (preg_split('/\s*,\s*/', (string) $tallasSouvenirs, -1, PREG_SPLIT_NO_EMPTY) as $parte) {
            $corte = strrpos($parte, ': ');
            if ($corte === false) {
                continue;
            }
            $talla = trim(substr($parte, $corte + 2));
            if ($talla !== '') {
                $tallas[trim(substr($parte, 0, $corte))][] = mb_strtoupper($talla);
            }
        }

        return $tallas;
    }

    /** Talla normalizada, o null si el participante no lleva polera. */
    private static function tallaPolera(?string $talla): ?string
    {
        $talla = trim((string) $talla);

        return $talla === '' || strcasecmp($talla, 'No shirt') === 0 ? null : mb_strtoupper($talla);
    }

    /** XS, S, M, L, XL, XXL... en orden de tamaño; lo desconocido al final, alfabético. */
    private static function compararTallas(string $a, string $b): int
    {
        $orden = ['2', '4', '6', '8', '10', '12', '14', '16', 'XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '2XL', 'XXXL', '3XL', '4XL'];
        $ia = array_search($a, $orden, true);
        $ib = array_search($b, $orden, true);

        return match (true) {
            $ia !== false && $ib !== false => $ia <=> $ib,
            $ia !== false => -1,
            $ib !== false => 1,
            default => strnatcasecmp($a, $b),
        };
    }

    /**
     * @return array{0: string, 1: string, 2: \Illuminate\Database\Eloquent\Collection<int, RetiroSitio>}
     */
    private function filtrar(Request $request, EventoRetiroConfig $evento, bool $saltarFirma = false): array
    {
        if (! $saltarFirma) {
            abort_unless($request->hasValidSignatureWhileIgnoring(['estado', 'q']), 403);
        }

        $estado = $request->query('estado', '');
        $estado = in_array($estado, RetiroSitio::ESTADOS, true) ? $estado : '';

        $q = trim((string) $request->query('q', ''));

        $query = RetiroSitio::where('evento_id', $evento->evento_id);
        if ($estado !== '') {
            $query->where('estado', $estado);
        }
        // Buscador por número/chip/nombre/CI (23/09/2026) — pedido del
        // usuario para encontrar rápido a alguien puntual dentro del
        // reporte, mismo criterio "un solo campo, varias columnas" que ya
        // usa PosController::buscar().
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('documento', 'like', "%{$q}%")
                    ->orWhere('nombre', 'like', "%{$q}%")
                    ->orWhere('apellido', 'like', "%{$q}%")
                    ->orWhere('numero_corredor', 'like', "%{$q}%")
                    ->orWhere('chip', 'like', "%{$q}%");
            });
        }

        return [$estado, $q, $query->orderBy('apellido')->get()];
    }

    private function resumen(EventoRetiroConfig $evento): array
    {
        $total = RetiroSitio::where('evento_id', $evento->evento_id)->count();
        $entregados = RetiroSitio::where('evento_id', $evento->evento_id)->where('estado', 'entregado')->count();

        return [
            'total' => $total,
            'entregados' => $entregados,
            'pendientes' => $total - $entregados,
            'porcentaje' => $total > 0 ? round(($entregados / $total) * 100) : 0,
        ];
    }
}
