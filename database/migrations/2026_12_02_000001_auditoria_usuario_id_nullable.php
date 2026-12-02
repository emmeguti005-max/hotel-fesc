<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-06: las acciones del portal del QR (huésped sin cuenta) también se auditan,
 * pero no tienen usuario. La columna pasa a admitir NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('auditoria', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable(false)->change();
        });
    }
};
