<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tarefas_ferramentas', function (Blueprint $table): void {
            $table->foreignId('id_tarefa')->constrained('tarefas', 'id_tarefa')->cascadeOnDelete();
            $table->foreignId('id_ferramenta')->constrained('ferramentas', 'id_ferramenta');
            $table->primary(['id_tarefa', 'id_ferramenta']);
            $table->index(['id_ferramenta', 'id_tarefa']);
        });

        DB::table('tarefas_ferramentas')->insertUsing(['id_tarefa', 'id_ferramenta'], DB::table('tarefas')
            ->whereNotNull('id_ferramenta')->select('id_tarefa', 'id_ferramenta'));

        Schema::table('tarefas', function (Blueprint $table): void {
            $table->dropForeign(['id_ferramenta']);
            $table->dropColumn('id_ferramenta');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('tarefas_ferramentas')->groupBy('id_tarefa')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('A estrutura anterior comporta apenas uma ferramenta por tarefa.');
        }

        Schema::table('tarefas', function (Blueprint $table): void {
            $table->foreignId('id_ferramenta')->nullable()->constrained('ferramentas', 'id_ferramenta');
        });

        DB::table('tarefas')->update([
            'id_ferramenta' => DB::table('tarefas_ferramentas')->select('id_ferramenta')
                ->whereColumn('tarefas_ferramentas.id_tarefa', 'tarefas.id_tarefa'),
        ]);

        Schema::dropIfExists('tarefas_ferramentas');
    }
};
