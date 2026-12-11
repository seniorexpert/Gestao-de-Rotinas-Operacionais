<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CadastroCatalogo
{
    /** @var array<string, array{campo: string, existente: string, inativo: string}> */
    private const NOMES = [
        'tarefas' => ['campo' => 'nome_tarefa', 'existente' => 'uma tarefa chamada', 'inativo' => 'inativa'],
        'ferramentas' => ['campo' => 'nome_ferramenta', 'existente' => 'uma ferramenta chamada', 'inativo' => 'inativa'],
        'locais' => ['campo' => 'nome_local', 'existente' => 'um local chamado', 'inativo' => 'inativo'],
    ];

    public function __construct(private ConsultaRotinas $consulta) {}

    /**
     * @param  array<string, mixed>  $dados
     * @param  list<int|string>  $unidades
     * @param  list<int|string>  $ferramentas
     */
    public function salvar(User $usuario, string $tabela, ?int $id, array $dados, array $unidades, string $recurso, array $ferramentas = [], ?string $campoNome = null): int
    {
        $chave = ConsultaRotinas::CHAVES_CATALOGO[$tabela];
        $unidades = array_map('intval', $unidades);
        $ferramentas = array_map('intval', $ferramentas);
        $campo = $tabela === 'locais' ? 'id_empresa' : 'id_empresas';

        return DB::transaction(function () use ($usuario, $tabela, $chave, $id, $dados, $unidades, $campo, $recurso, $ferramentas, $campoNome): int {
            $empresas = $this->consulta->empresas($usuario)->pluck('id_empresa')->map(fn ($id): int => (int) $id)->all();
            if (array_diff($unidades, $empresas) !== []) {
                throw ValidationException::withMessages([$campo => 'Selecione apenas unidades às quais você tem acesso.']);
            }

            $agora = now();
            $anterior = null;
            $atuais = [];

            if ($id === null) {
                $dados = ['status' => true, ...$dados];
            } else {
                $consulta = DB::table($tabela)->where($chave, $id);
                $registro = (clone $consulta)->lockForUpdate()->first(array_keys($dados));
                abort_unless($registro, 404);
                $anterior = (array) $registro;
                $atuais = DB::table($tabela.'_empresas')->where($chave, $id)
                    ->orderBy('id_empresa')->pluck('id_empresa')->map(fn ($id): int => (int) $id)->all();
                abort_unless($usuario->isAdmin() || ($atuais !== [] && array_diff($atuais, $empresas) === []), 404);
            }

            if ($tabela === 'locais' && count($atuais) > 1) {
                if (array_diff($unidades, $atuais) !== []) {
                    throw ValidationException::withMessages([$campo => 'Este local está compartilhado no histórico. Cadastre um novo local para outra unidade.']);
                }
                $unidades = $atuais;
            }
            if (array_key_exists($recurso, $dados)) {
                $this->impedirNomeDuplicado($tabela, $chave, $recurso, (string) $dados[$recurso], $id, $unidades, $campoNome);
            }
            $ferramentasAtuais = [];
            if ($tabela === 'tarefas') {
                if ($id !== null) {
                    $ferramentasAtuais = DB::table('tarefas_ferramentas')->where('id_tarefa', $id)
                        ->orderBy('id_ferramenta')->pluck('id_ferramenta')->map(fn ($id): int => (int) $id)->all();
                }
                $this->validarFerramentas($ferramentas, $unidades, $ferramentasAtuais, $atuais);
            }

            $removidas = array_values(array_diff($atuais, $unidades));
            if ($removidas !== []) {
                $this->verificarDependencias($tabela, $chave, $id, $removidas, $campo);
            }

            if ($id === null) {
                $id = DB::table($tabela)->insertGetId([...$dados, 'created_at' => $agora, 'updated_at' => $agora], $chave);
            } else {
                $consulta->update([...$dados, 'updated_at' => $agora]);
            }

            if ($removidas !== []) {
                DB::table($tabela.'_empresas')->where($chave, $id)->whereIn('id_empresa', $removidas)->delete();
            }
            $novas = array_diff($unidades, $atuais);
            if ($novas !== []) {
                DB::table($tabela.'_empresas')->insert(array_map(
                    fn (int $unidade): array => [$chave => $id, 'id_empresa' => $unidade],
                    array_values($novas),
                ));
            }

            if ($tabela === 'tarefas') {
                $this->sincronizarFerramentas($id, $ferramentas, $ferramentasAtuais);
                $dados['id_ferramentas'] = $ferramentas;
                if ($anterior !== null) {
                    $anterior['id_ferramentas'] = $ferramentasAtuais;
                }
            }

            AuditoriaService::registrar(
                $anterior === null ? 'CREATE' : 'UPDATE',
                $tabela,
                (string) $id,
                $anterior === null ? null : [...$anterior, 'id_empresas' => $atuais],
                [...$dados, 'id_empresas' => $unidades],
                ($anterior === null ? 'Cadastro de ' : 'Edição de ').$recurso,
                idEmpresa: count($unidades) === 1 ? $unidades[0] : null,
            );

            return (int) $id;
        }, 3);
    }

    /**
     * @param  list<int>  $ferramentas
     * @param  list<int>  $unidades
     * @param  list<int>  $ferramentasAtuais
     * @param  list<int>  $unidadesAtuais
     */
    private function validarFerramentas(array $ferramentas, array $unidades, array $ferramentasAtuais, array $unidadesAtuais): void
    {
        if ($ferramentas === []) {
            return;
        }

        $permitidas = DB::table('ferramentas')->whereIntegerInRaw('id_ferramenta', $ferramentas)
            ->orderBy('id_ferramenta')->lockForUpdate()->pluck('status', 'id_ferramenta')->filter()->keys()->all();
        $vinculadas = DB::table('ferramentas_empresas')->whereIntegerInRaw('id_ferramenta', $ferramentas)
            ->whereIntegerInRaw('id_empresa', $unidades)->distinct()->pluck('id_ferramenta')->all();
        if (array_diff($unidades, $unidadesAtuais) === []) {
            $permitidas = [...$permitidas, ...$ferramentasAtuais];
        }

        if (array_diff($ferramentas, $permitidas) !== [] || array_diff($ferramentas, $vinculadas) !== []) {
            throw ValidationException::withMessages(['id_ferramenta' => 'Selecione apenas ferramentas ativas das unidades da tarefa.']);
        }
    }

    /**
     * @param  list<int>  $ferramentas
     * @param  list<int>  $atuais
     */
    private function sincronizarFerramentas(int $id, array $ferramentas, array $atuais): void
    {
        $removidas = array_diff($atuais, $ferramentas);
        if ($removidas !== []) {
            DB::table('tarefas_ferramentas')->where('id_tarefa', $id)->whereIntegerInRaw('id_ferramenta', $removidas)->delete();
        }

        foreach (array_chunk(array_diff($ferramentas, $atuais), 500) as $novas) {
            DB::table('tarefas_ferramentas')->insert(array_map(
                fn (int $ferramenta): array => ['id_tarefa' => $id, 'id_ferramenta' => $ferramenta],
                $novas,
            ));
        }
    }

    /**
     * Impede outro cadastro com o mesmo nome (sem diferenciar maiúsculas, acentos e espaços) nas mesmas unidades.
     *
     * @param  list<int>  $unidades
     */
    private function impedirNomeDuplicado(string $tabela, string $chave, string $coluna, string $nome, ?int $id, array $unidades, ?string $campoNome): void
    {
        $nomeNormalizado = self::normalizarNome($nome);

        $existente = DB::table($tabela.' as c')
            ->join($tabela.'_empresas as v', 'v.'.$chave, '=', 'c.'.$chave)
            ->join('empresas as e', 'e.id_empresa', '=', 'v.id_empresa')
            ->whereIn('v.id_empresa', $unidades)
            ->when($id !== null, fn ($consulta) => $consulta->where('c.'.$chave, '<>', $id))
            ->orderBy('e.empresa')
            ->get(['c.'.$coluna.' as nome', 'c.status', 'e.empresa'])
            ->first(fn (object $registro): bool => self::normalizarNome((string) $registro->nome) === $nomeNormalizado);

        if ($existente) {
            ['campo' => $campo, 'existente' => $descricao, 'inativo' => $inativo] = self::NOMES[$tabela];
            $situacao = $existente->status ? '' : " ({$inativo}, reative o cadastro existente)";

            throw ValidationException::withMessages([
                ($campoNome ?? $campo) => "Já existe {$descricao} \"{$existente->nome}\" na unidade {$existente->empresa}{$situacao}.",
            ]);
        }
    }

    public static function normalizarNome(string $nome): string
    {
        return Str::of($nome)->ascii()->lower()->squish()->toString();
    }

    /** @param list<int> $unidades */
    private function verificarDependencias(string $tabela, string $chave, int $id, array $unidades, string $campo): void
    {
        $vinculada = $tabela === 'ferramentas'
            ? DB::table('tarefas_ferramentas as tf')->join('tarefas_empresas as v', 'tf.id_tarefa', '=', 'v.id_tarefa')
                ->where('tf.id_ferramenta', $id)->whereIn('v.id_empresa', $unidades)->exists()
            : DB::table('rotinas')->where($chave, $id)->whereIn('id_empresa', $unidades)->exists();

        if ($vinculada) {
            throw ValidationException::withMessages([$campo => 'Uma das unidades removidas ainda usa este cadastro. Mantenha o vínculo ou altere os registros que o utilizam.']);
        }
    }
}
