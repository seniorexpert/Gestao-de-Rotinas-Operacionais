<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

class CadastroLocais
{
    private const PADRAO_AMBIENTE_COM_NUMERO = '^(?:quarto|apartamento|banheiro|sala|varanda)s?\b';

    public function __construct(private CadastroCatalogo $catalogo, private ConsultaRotinas $consulta) {}

    /** @param array{id?: int, id_empresa: int, status?: bool, nome_local?: string, estrutura?: array<string, int|string|null>} $entrada */
    public function salvar(User $usuario, array $entrada): void
    {
        $id = isset($entrada['id']) ? (int) $entrada['id'] : null;
        $unidade = (int) $entrada['id_empresa'];
        $situacao = isset($entrada['status']) ? ['status' => (bool) $entrada['status']] : [];
        $estrutura = $entrada['estrutura'] ?? null;
        abort_if(! $usuario->isAdmin() && (
            ($estrutura['id_complexo'] ?? null) === 'novo' || ($estrutura['id_setor'] ?? null) === 'novo'
        ), 403, 'Somente administradores podem adicionar complexos e setores / pavimentos.');

        DB::transaction(function () use ($usuario, $entrada, $id, $unidade, $situacao, $estrutura): void {
            $permitidas = $this->consulta->empresas($usuario)->pluck('id_empresa')->map(fn ($valor): int => (int) $valor)->all();
            if (! in_array($unidade, $permitidas, true)) {
                throw ValidationException::withMessages(['id_empresa' => 'Selecione apenas unidades às quais você tem acesso.']);
            }

            $vinculos = DB::table('locais_empresas')->where('id_local', $id);
            $unidadesAtuais = $id === null ? [] : $vinculos->pluck('id_empresa')->map(fn ($valor): int => (int) $valor)->all();
            DB::table('empresas')->whereIntegerInRaw('id_empresa', [$unidade, ...$unidadesAtuais])
                ->orderBy('id_empresa')->lockForUpdate()->pluck('id_empresa');

            $atual = $id === null ? null : DB::table('locais')->where('id_local', $id)->lockForUpdate()->first();
            $unidadesAtuais = $id === null ? [] : $vinculos->pluck('id_empresa')->map(fn ($valor): int => (int) $valor)->all();
            if ($id !== null) {
                abort_unless($atual && ($usuario->isAdmin() || ($unidadesAtuais !== [] && array_diff($unidadesAtuais, $permitidas) === [])), 404);
            }

            if ($estrutura === null) {
                $nome = $entrada['nome_local'];
                if (isset($atual->id_complexo)) {
                    if ($unidadesAtuais !== [$unidade] || CadastroCatalogo::normalizarNome($nome) !== CadastroCatalogo::normalizarNome($atual->local)) {
                        $this->invalido('id_complexo', 'Use o formulário de Locais para alterar a hierarquia deste cadastro.');
                    }
                    $nome = $atual->local;
                }

                $this->catalogo->salvar($usuario, 'locais', $id, ['local' => $nome, ...$situacao], [$unidade], 'local');

                return;
            }

            if (count($unidadesAtuais) > 1) {
                $this->invalido('id_complexo', 'Este local está compartilhado no histórico. Cadastre um novo local para organizar a hierarquia por unidade.');
            }

            $complexo = $this->opcao($unidade, 'complexo', $estrutura);
            $setor = $this->opcao($unidade, 'setor', $estrutura, (int) $complexo->id_opcao);
            $comodo = $this->opcao($unidade, 'comodo', $estrutura);
            $leito = $this->opcao($unidade, 'leito', $estrutura);
            [$quarto, $numero] = $this->resolverNumero($usuario, $unidade, $complexo, $setor, $comodo, $leito, $estrutura, $atual);
            $dados = $this->montarLocal($complexo, $setor, $comodo, $quarto, $leito, $numero);
            $filhos = $id === null ? collect() : DB::table('locais')->where('id_quarto', $id)->orderBy('id_local')->get();

            if ($filhos->isNotEmpty()) {
                if ($unidadesAtuais !== [$unidade]) {
                    throw ValidationException::withMessages(['id_empresa' => 'Mantenha o quarto na unidade dos locais vinculados.']);
                }
                if ($dados['id_comodo'] !== (int) $atual->id_comodo || $quarto !== null) {
                    $this->invalido('id_comodo', 'Mantenha o cadastro como quarto enquanto houver locais vinculados a ele.');
                }
            }

            $campoNome = match (true) {
                $leito !== null => 'estrutura.id_leito',
                $this->ehQuarto($comodo) => 'estrutura.id_numero',
                default => 'estrutura.id_comodo',
            };
            $this->catalogo->salvar($usuario, 'locais', $id, [...$dados, ...$situacao], [$unidade], 'local', campoNome: $campoNome);

            if ($filhos->isNotEmpty() && $atual->local !== $dados['local']) {
                foreach ($filhos as $filho) {
                    $local = $dados['local'].' > '.Str::afterLast($filho->local, ' > ');
                    $this->validarTamanho($local, 'id_comodo');
                    $this->catalogo->salvar($usuario, 'locais', (int) $filho->id_local, [
                        'local' => $local,
                        'id_complexo' => $dados['id_complexo'],
                        'id_setor' => $dados['id_setor'],
                        'numero' => $dados['numero'],
                    ], [$unidade], 'local', campoNome: $campoNome);
                }
            }
        }, 3);
    }

    /** @return array{opcoes: Collection<int, stdClass>, numeros: Collection<int, stdClass>, leitosPorQuarto: Collection, podeCriarEstrutura: bool, padraoAmbienteComNumero: string} */
    public function opcoesDoFormulario(User $usuario): array
    {
        $leitosPorQuarto = DB::table('locais as l')->join('locais_empresas as v', 'v.id_local', '=', 'l.id_local')
            ->whereIn('v.id_empresa', $this->consulta->empresas($usuario))
            ->whereNotNull('l.id_quarto')->whereNotNull('l.id_leito')->get(['l.id_quarto', 'l.id_leito'])
            ->groupBy('id_quarto')->map(fn (Collection $leitos): array => $leitos->pluck('id_leito')->all());

        return [
            'podeCriarEstrutura' => $usuario->isAdmin(),
            'padraoAmbienteComNumero' => self::PADRAO_AMBIENTE_COM_NUMERO,
            'leitosPorQuarto' => $leitosPorQuarto,
            'opcoes' => DB::table('locais_opcoes')->whereIn('id_empresa', $this->consulta->empresas($usuario))
                ->orderBy('nome')->get(['id_opcao as id', 'id_empresa', 'id_pai', 'tipo', 'nome']),
            'numeros' => $this->numerosDeAmbientes()->whereIn('v.id_empresa', $this->consulta->empresas($usuario))
                ->orderBy('l.local')->get([
                    'l.id_local as id', 'v.id_empresa', 'l.id_complexo', 'l.id_setor', 'l.id_comodo', 'l.id_quarto',
                    'l.numero', 'l.status', 'comodo.nome as comodo',
                ]),
        ];
    }

    /** @param list<array{complexo: string, setor: string, comodo: string, numero: string, leito: string, quarto: string, local_geral: string}> $linhas */
    public function importar(int $unidade, array $linhas): int
    {
        return DB::transaction(function () use ($unidade, $linhas): int {
            DB::table('empresas')->where('id_empresa', $unidade)->lockForUpdate()->sole(['id_empresa']);
            $existentes = DB::table('locais as l')->join('locais_empresas as v', 'v.id_local', '=', 'l.id_local')
                ->where('v.id_empresa', $unidade)->orderBy('l.id_local')->get(['l.*'])
                ->keyBy(fn (stdClass $local): string => CadastroCatalogo::normalizarNome($local->local));
            $quartos = [];
            $importados = 0;
            $agora = now();

            foreach ($linhas as $linha) {
                $estrutura = ['numero' => $linha['numero'] === '' ? null : $linha['numero']];
                foreach (['complexo', 'setor', 'comodo', 'leito'] as $tipo) {
                    if ($linha[$tipo] !== '') {
                        $estrutura['id_'.$tipo] = 'novo';
                        $estrutura['novo_'.$tipo] = $linha[$tipo];
                    }
                }
                $quarto = $linha['quarto'] === '' ? null : ($quartos[$linha['quarto']] ?? throw new RuntimeException('Quarto ausente na carga de locais: '.$linha['quarto']));
                $complexo = $this->opcao($unidade, 'complexo', $estrutura);
                $setor = $this->opcao($unidade, 'setor', $estrutura, (int) $complexo->id_opcao);
                $comodo = $this->opcao($unidade, 'comodo', $estrutura);
                $leito = $this->opcao($unidade, 'leito', $estrutura);
                $dados = $this->montarLocal($complexo, $setor, $comodo, $quarto, $leito, $estrutura['numero']);
                $chave = CadastroCatalogo::normalizarNome($linha['local_geral']);
                if (CadastroCatalogo::normalizarNome($dados['local']) !== $chave) {
                    throw new RuntimeException('Caminho divergente na carga de locais: '.$linha['local_geral']);
                }

                $existente = $existentes->get($chave);
                if ($existente === null) {
                    $id = DB::table('locais')->insertGetId([...$dados, 'status' => true, 'created_at' => $agora, 'updated_at' => $agora], 'id_local');
                    DB::table('locais_empresas')->insert(['id_local' => $id, 'id_empresa' => $unidade]);
                    $existentes->put($chave, (object) ['id_local' => $id, ...$dados]);
                    $importados++;
                } else {
                    $id = $existente->id_local;
                    if ($existente->id_complexo === null) {
                        if (DB::table('locais_empresas')->where('id_local', $id)->count() > 1) {
                            throw new RuntimeException('A carga encontrou um local compartilhado com o mesmo caminho: '.$linha['local_geral']);
                        }
                        DB::table('locais')->where('id_local', $id)->update([...$dados, 'updated_at' => $agora]);
                    } elseif (collect($dados)->except('local')->contains(fn ($valor, $campo): bool => (string) $existente->{$campo} !== (string) $valor)) {
                        throw new RuntimeException('A carga encontrou um local com o mesmo caminho e outra hierarquia: '.$linha['local_geral']);
                    }
                }
                if ($linha['comodo'] === 'Quarto' && $quarto === null) {
                    $quartos[$linha['local_geral']] = (object) ['id_local' => $id, ...$dados];
                }
            }

            return $importados;
        }, 3);
    }

    /** @param array<string, int|string|null> $estrutura */
    private function opcao(int $unidade, string $tipo, array $estrutura, ?int $idPai = null): ?stdClass
    {
        $escolha = $estrutura['id_'.$tipo] ?? null;
        if ($escolha === null) {
            return null;
        }

        $opcoes = DB::table('locais_opcoes')->where('id_empresa', $unidade)->where('tipo', $tipo)->where('id_pai', $idPai);
        if ($escolha === 'novo') {
            $nome = Str::squish($estrutura['novo_'.$tipo]);
            $chave = $this->chaveOpcao($nome, $idPai);
            $existente = $opcoes->where('chave', $chave)->first();
            if ($existente !== null) {
                return $existente;
            }

            $id = DB::table('locais_opcoes')->insertGetId([
                'id_empresa' => $unidade, 'id_pai' => $idPai, 'tipo' => $tipo, 'nome' => $nome, 'chave' => $chave,
            ], 'id_opcao');

            return (object) ['id_opcao' => $id, 'nome' => $nome];
        }

        return $opcoes->where('id_opcao', $escolha)->first()
            ?? $this->invalido('id_'.$tipo, 'Selecione uma opção válida para a unidade e o complexo escolhidos.');
    }

    /**
     * @param  array<string, int|string|null>  $estrutura
     * @return array{?stdClass, ?string}
     */
    private function resolverNumero(User $usuario, int $unidade, stdClass $complexo, ?stdClass $setor, stdClass $comodo, ?stdClass $leito, array $estrutura, ?stdClass $atual): array
    {
        $escolha = $estrutura['id_numero'] ?? null;
        $numero = isset($estrutura['numero']) ? Str::squish($estrutura['numero']) : null;
        $ehQuarto = $this->ehQuarto($comodo);

        if ($leito !== null && ! $ehQuarto) {
            $this->invalido('id_comodo', 'Selecione o cômodo Quarto para cadastrar um leito.');
        }

        if (! preg_match('~'.self::PADRAO_AMBIENTE_COM_NUMERO.'~', CadastroCatalogo::normalizarNome($comodo->nome))) {
            if ($escolha !== null || filled($numero)) {
                $this->invalido('id_numero', 'O número está disponível para quartos, apartamentos, banheiros, salas e varandas.');
            }

            if ($atual && (int) $atual->id_comodo === (int) $comodo->id_opcao
                && (int) $atual->id_complexo === (int) $complexo->id_opcao
                && (int) $atual->id_setor === (int) $setor?->id_opcao) {
                $escolha = $atual->id_quarto === null ? null : $atual->id_local;
                $numero = $atual->numero;
            }
        }

        if ($escolha !== null && $escolha !== 'novo') {
            $numeros = $this->numerosDeAmbientes()->where('v.id_empresa', $unidade)
                ->where('l.id_complexo', $complexo->id_opcao)->where('l.id_setor', $setor?->id_opcao);
            $referencia = (clone $numeros)->where('l.id_comodo', $comodo->id_opcao)->where('l.id_local', $escolha)
                ->when($ehQuarto, fn (Builder $consulta): Builder => $consulta->whereNull('l.id_quarto'))
                ->first(['l.*']);
            $mesmoLocal = $referencia !== null && (int) $referencia->id_local === (int) $atual?->id_local;
            if ($referencia === null || (! $referencia->status && ! $mesmoLocal && (int) $referencia->id_local !== (int) $atual?->id_quarto)) {
                $this->invalido('id_numero', 'Selecione um número cadastrado para o ambiente e pavimento escolhidos.');
            }

            if ($ehQuarto && $leito === null) {
                if (! $mesmoLocal) {
                    $this->invalido('id_numero', 'O quarto já está cadastrado. Selecione ou adicione um leito, ou informe outro número.');
                }

                return [null, $referencia->numero];
            }

            if ($ehQuarto) {
                if ($mesmoLocal) {
                    $this->invalido('id_numero', 'Use Novo registro para cadastrar um local com este número de quarto.');
                }

                return [$referencia, $referencia->numero];
            }

            if ($referencia->id_quarto === null) {
                return [null, $referencia->numero];
            }

            $quarto = $numeros->where('l.id_local', $referencia->id_quarto)->whereNull('l.id_quarto')
                ->where('comodo.chave', $this->chaveOpcao('Quarto'))->first(['l.*']);
            if ($quarto === null || (! $quarto->status && (int) $quarto->id_local !== (int) $atual?->id_quarto)) {
                $this->invalido('id_numero', 'O quarto vinculado a este número está indisponível.');
            }

            return [$quarto, $referencia->numero];
        }

        if ($leito === null) {
            return [null, $numero];
        }

        if (! filled($numero)) {
            $this->invalido('id_numero', 'Selecione ou adicione o número do quarto para cadastrar o leito.');
        }
        $dados = $this->montarLocal($complexo, $setor, $comodo, null, null, $numero);
        $id = $this->catalogo->salvar($usuario, 'locais', null, $dados, [$unidade], 'local', campoNome: 'estrutura.numero');

        return [(object) ['id_local' => $id, ...$dados], $numero];
    }

    private function numerosDeAmbientes(): Builder
    {
        return DB::table('locais as l')->join('locais_empresas as v', 'v.id_local', '=', 'l.id_local')
            ->join('locais_opcoes as comodo', 'comodo.id_opcao', '=', 'l.id_comodo')
            ->where('comodo.tipo', 'comodo')->whereNull('l.id_leito')
            ->where(fn (Builder $consulta): Builder => $consulta->whereNotNull('l.numero')->orWhereNotNull('l.id_quarto')
                ->orWhere('comodo.chave', $this->chaveOpcao('Quarto')));
    }

    /** @return array{local: string, id_complexo: int, id_setor: ?int, id_quarto: ?int, id_comodo: int, numero: ?string, id_leito: ?int} */
    private function montarLocal(stdClass $complexo, ?stdClass $setor, stdClass $comodo, ?stdClass $quarto, ?stdClass $leito, ?string $numero): array
    {
        $numero = $quarto !== null ? $quarto->numero : $numero;
        $partes = $quarto !== null
            ? [$quarto->local, $leito->nome ?? $comodo->nome]
            : [$complexo->nome, $setor?->nome, $comodo->nome.($numero !== null ? ' '.$numero : '')];
        $local = implode(' > ', array_filter($partes, filled(...)));
        $this->validarTamanho($local, $leito === null ? 'id_comodo' : 'id_leito');

        return [
            'local' => $local,
            'id_complexo' => (int) $complexo->id_opcao,
            'id_setor' => isset($setor->id_opcao) ? (int) $setor->id_opcao : null,
            'id_quarto' => isset($quarto->id_local) ? (int) $quarto->id_local : null,
            'id_comodo' => (int) $comodo->id_opcao,
            'numero' => $numero,
            'id_leito' => isset($leito->id_opcao) ? (int) $leito->id_opcao : null,
        ];
    }

    private function ehQuarto(stdClass $comodo): bool
    {
        return CadastroCatalogo::normalizarNome($comodo->nome) === 'quarto';
    }

    private function chaveOpcao(string $nome, ?int $idPai = null): string
    {
        $normalizado = CadastroCatalogo::normalizarNome($nome) ?: Str::lower($nome);

        return hash('sha256', ($idPai ?? 0).':'.$normalizado);
    }

    private function validarTamanho(string $local, string $campo): void
    {
        if (strlen(mb_convert_encoding($local, 'UTF-16LE', 'UTF-8')) > 510) {
            $this->invalido($campo, 'O caminho completo deve ter no máximo 255 caracteres.');
        }
    }

    private function invalido(string $campo, string $mensagem): never
    {
        throw ValidationException::withMessages(['estrutura.'.$campo => $mensagem]);
    }
}
