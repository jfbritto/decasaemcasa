<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quem pediu para não receber divulgação (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT9). Só criação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_opt_outs', function (Blueprint $table) {
            $table->id();
            // Normalizado; binário para "joão@" e "joao@" nunca se confundirem
            $table->string('email')->collation('utf8mb4_bin')->unique();
            $table->timestamp('opted_out_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_opt_outs');
    }
};
