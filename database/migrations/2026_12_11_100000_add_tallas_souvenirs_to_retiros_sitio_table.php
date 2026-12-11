<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Talla de cada souvenir (11/12/2026) — columna `TallasSouvenirs` del CSV
     * del organizador en ApiRestEvent ("Polera: M, Croptop (Solo Damas): S").
     * `talla` sigue siendo solo la de la polera; esto suma la del croptop y
     * cualquier otro ítem con talla, para el reporte de material por entregar.
     */
    public function up(): void
    {
        Schema::table('retiros_sitio', function (Blueprint $table) {
            $table->text('tallas_souvenirs')->nullable()->after('souvenirs');
        });
    }

    public function down(): void
    {
        Schema::table('retiros_sitio', function (Blueprint $table) {
            $table->dropColumn('tallas_souvenirs');
        });
    }
};
