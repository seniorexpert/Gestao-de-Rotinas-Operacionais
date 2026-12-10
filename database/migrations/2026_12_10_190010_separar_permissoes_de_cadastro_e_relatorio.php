<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABELAS = [
        'permissoes_grupos_acesso' => 'id_grupo_acesso',
        'permissoes_usuarios' => 'id_usuario',
    ];

    private const RELATORIOS_POR_CADASTRO = [
        'rotinas' => 'relatorio_rotinas',
        'tarefas' => 'relatorio_tarefas',
        'ferramentas' => 'relatorio_ferramentas',
        'locais' => 'relatorio_locais',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::TABELAS as $tabela => $chave) {
                foreach (self::RELATORIOS_POR_CADASTRO as $cadastro => $relatorio) {
                    $regrasAnteriores = DB::table($tabela.' as cadastro')
                        ->select('cadastro.'.$chave)
                        ->selectRaw('?, CASE WHEN cadastro.nivel = 0 THEN 0 ELSE 1 END', [$relatorio])
                        ->where('cadastro.modulo', $cadastro)
                        ->whereNotExists(function (Builder $consulta) use ($tabela, $chave, $relatorio): void {
                            $consulta->selectRaw('1')->from($tabela.' as relatorio')
                                ->whereColumn('relatorio.'.$chave, 'cadastro.'.$chave)
                                ->where('relatorio.modulo', $relatorio);
                        });

                    DB::table($tabela)->insertUsing([$chave, 'modulo', 'nivel'], $regrasAnteriores);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (array_keys(self::TABELAS) as $tabela) {
                DB::table($tabela)->whereIn('modulo', array_values(self::RELATORIOS_POR_CADASTRO))->delete();
            }
        });
    }
};
