@extends('layouts.app')

@section('title', 'Entregas en sitio — '.($evento->evento_nombre ?? 'Evento '.$evento->evento_id))

@section('content')
<div class="max-w-4xl mx-auto">
    <h1 class="text-xl font-bold mb-1">{{ $evento->evento_nombre ?? 'Evento '.$evento->evento_id }}</h1>
    <p class="text-sm text-slate-500 mb-5">Reporte de entregas en sitio (retiro en el evento) — actualizado en tiempo real.</p>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
        <x-card class="!mb-0 text-center">
            <div class="text-2xl font-bold">{{ $resumen['total'] }}</div>
            <div class="text-xs text-slate-500">Total</div>
        </x-card>
        <x-card class="!mb-0 text-center">
            <div class="text-2xl font-bold text-green-700">{{ $resumen['entregados'] }}</div>
            <div class="text-xs text-slate-500">Entregados</div>
        </x-card>
        <x-card class="!mb-0 text-center">
            <div class="text-2xl font-bold text-amber-700">{{ $resumen['pendientes'] }}</div>
            <div class="text-xs text-slate-500">Pendientes</div>
        </x-card>
        <x-card class="!mb-0 text-center">
            <div class="text-2xl font-bold">{{ $resumen['porcentaje'] }}%</div>
            <div class="text-xs text-slate-500">Entregado</div>
        </x-card>
    </div>

    {{-- Poleras y souvenirs que faltan entregar (11/12/2026) — sobre todo el
         evento, no depende del filtro/buscador de abajo. --}}
    <div class="flex items-center mb-2">
        <h2 class="text-base font-semibold">Material por entregar</h2>
        <a href="{{ $inventarioCsvUrl }}"
           class="ml-auto px-3 py-1.5 rounded-md bg-white border border-slate-300 hover:bg-slate-50 text-sm">Descargar CSV de material</a>
    </div>
    <div class="grid sm:grid-cols-2 gap-3 mb-5">
        @foreach (['poleras' => ['Poleras por talla', 'Talla', 'Ningún participante lleva polera.'], 'souvenirs' => ['Souvenirs', 'Souvenir', 'Ningún participante lleva souvenirs.']] as $clave => [$titulo, $columna, $vacio])
            <x-card class="!mb-0 !p-0 overflow-x-auto">
                <div class="px-3 py-2 font-semibold text-sm border-b border-slate-100">{{ $titulo }}</div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left">
                        <tr>
                            <th class="px-3 py-2">{{ $columna }}</th>
                            <th class="px-3 py-2 text-right">Faltan</th>
                            <th class="px-3 py-2 text-right">Entregados</th>
                            <th class="px-3 py-2 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inventario[$clave] as $item => $c)
                            <tr class="border-t border-slate-100">
                                <td class="px-3 py-2">{{ $item }}</td>
                                <td class="px-3 py-2 text-right font-bold {{ $c['pendientes'] > 0 ? 'text-amber-700' : 'text-slate-400' }}">{{ $c['pendientes'] }}</td>
                                <td class="px-3 py-2 text-right text-green-700">{{ $c['entregados'] }}</td>
                                <td class="px-3 py-2 text-right">{{ $c['total'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-4 text-center text-slate-400">{{ $vacio }}</td></tr>
                        @endforelse
                    </tbody>
                    @if (count($inventario[$clave]) > 1)
                        <tfoot class="bg-slate-50 font-semibold">
                            <tr class="border-t border-slate-200">
                                <td class="px-3 py-2">Total</td>
                                <td class="px-3 py-2 text-right text-amber-700">{{ array_sum(array_column($inventario[$clave], 'pendientes')) }}</td>
                                <td class="px-3 py-2 text-right text-green-700">{{ array_sum(array_column($inventario[$clave], 'entregados')) }}</td>
                                <td class="px-3 py-2 text-right">{{ array_sum(array_column($inventario[$clave], 'total')) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </x-card>
        @endforeach
    </div>

    <form method="GET" action="{{ request()->url() }}" class="mb-3">
        <input type="hidden" name="signature" value="{{ request()->query('signature') }}">
        @if ($estadoSeleccionado !== '')
            <input type="hidden" name="estado" value="{{ $estadoSeleccionado }}">
        @endif
        <div class="flex gap-2">
            <input type="text" name="q" value="{{ $qSeleccionado }}" placeholder="Buscar por número, chip, nombre o CI..."
                   class="flex-1 border border-slate-300 rounded-md px-3 py-2 text-sm">
            <button type="submit" class="px-4 py-2 rounded-md bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold">Buscar</button>
            @if ($qSeleccionado !== '')
                <a href="{{ request()->fullUrlWithQuery(['q' => null]) }}" class="px-3 py-2 rounded-md bg-white border border-slate-300 text-sm">Limpiar</a>
            @endif
        </div>
    </form>

    <div class="flex gap-2 mb-3 text-sm">
        <a href="{{ request()->fullUrlWithQuery(['estado' => null]) }}"
           class="px-3 py-1.5 rounded-md {{ $estadoSeleccionado === '' ? 'bg-brand-600 text-white' : 'bg-white border border-slate-300' }}">Todos</a>
        <a href="{{ request()->fullUrlWithQuery(['estado' => 'pendiente']) }}"
           class="px-3 py-1.5 rounded-md {{ $estadoSeleccionado === 'pendiente' ? 'bg-brand-600 text-white' : 'bg-white border border-slate-300' }}">Pendientes</a>
        <a href="{{ request()->fullUrlWithQuery(['estado' => 'entregado']) }}"
           class="px-3 py-1.5 rounded-md {{ $estadoSeleccionado === 'entregado' ? 'bg-brand-600 text-white' : 'bg-white border border-slate-300' }}">Entregados</a>
        <a href="{{ $csvUrl }}"
           class="ml-auto px-3 py-1.5 rounded-md bg-white border border-slate-300 hover:bg-slate-50">Descargar CSV</a>
    </div>

    <x-card class="!p-0 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-left">
                <tr>
                    <th class="px-3 py-2">Nombre</th>
                    <th class="px-3 py-2">Documento</th>
                    <th class="px-3 py-2">N° corredor</th>
                    <th class="px-3 py-2">Chip</th>
                    <th class="px-3 py-2">Categoría</th>
                    <th class="px-3 py-2">Estado</th>
                    <th class="px-3 py-2">Entregado por</th>
                    <th class="px-3 py-2">Entregado el</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($retiros as $r)
                    <tr class="border-t border-slate-100">
                        <td class="px-3 py-2">{{ $r->nombre }} {{ $r->apellido }}</td>
                        <td class="px-3 py-2">{{ $r->documento }}</td>
                        <td class="px-3 py-2">{{ $r->numero_corredor ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $r->chip ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $r->categoria }}</td>
                        <td class="px-3 py-2">
                            @if ($r->estado === 'entregado')
                                <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-800 text-xs font-medium">Entregado</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-medium">Pendiente</span>
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $r->entregado_por ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $r->entregado_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-slate-400">Sin participantes para este filtro.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>
</div>
@endsection
