<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('locais_opcoes', function (Blueprint $table) {
            $table->id('id_opcao');
            $table->foreignId('id_empresa')->constrained('empresas', 'id_empresa');
            $table->foreignId('id_pai')->nullable()->constrained('locais_opcoes', 'id_opcao');
            $table->string('tipo', 12);
            $table->string('nome', 200);
            $table->char('chave', 64);
            $table->unique(['id_empresa', 'tipo', 'chave']);
        });

        Schema::table('locais', function (Blueprint $table) {
            $table->foreignId('id_complexo')->nullable()->constrained('locais_opcoes', 'id_opcao');
            $table->foreignId('id_setor')->nullable()->constrained('locais_opcoes', 'id_opcao');
            $table->foreignId('id_quarto')->nullable()->constrained('locais', 'id_local');
            $table->foreignId('id_comodo')->nullable()->constrained('locais_opcoes', 'id_opcao');
            $table->string('numero', 60)->nullable();
            $table->foreignId('id_leito')->nullable()->constrained('locais_opcoes', 'id_opcao');
            $table->index('id_quarto');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('locais', function (Blueprint $table) {
            $table->dropIndex(['id_quarto']);
            foreach (['id_complexo', 'id_setor', 'id_quarto', 'id_comodo', 'id_leito'] as $campo) {
                $table->dropConstrainedForeignId($campo);
            }
            $table->dropColumn('numero');
        });

        Schema::dropIfExists('locais_opcoes');
    }
};
