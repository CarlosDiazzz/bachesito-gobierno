<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Módulo DSS (Proyecto Integrador DSTD): severidad "informativo" para anomalías que no afectan el
// cálculo (número exterior y nombre de vía faltantes) y no deben contar como advertencia.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dss_etl_anomalias', function (Blueprint $table) {
            $table->enum('severidad', ['error', 'advertencia', 'informativo'])->change();
        });
    }

    public function down(): void
    {
        DB::table('dss_etl_anomalias')->where('severidad', 'informativo')->update(['severidad' => 'advertencia']);

        Schema::table('dss_etl_anomalias', function (Blueprint $table) {
            $table->enum('severidad', ['error', 'advertencia'])->change();
        });
    }
};
