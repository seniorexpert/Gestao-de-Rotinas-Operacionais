<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Database\Seeders\GardenVilleLocaisSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CadastroLocaisTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_cadastra_leito_e_novo_numero_de_quarto_no_mesmo_formulario(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $referencia = DB::table('locais')->where('local', 'Prédio Principal > Térreo > Quarto 109B')->sole();

        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'status' => '0',
            'estrutura' => [
                'id_complexo' => $referencia->id_complexo, 'id_setor' => $referencia->id_setor,
                'id_comodo' => $referencia->id_comodo, 'id_numero' => 'novo', 'numero' => '120B',
                'id_leito' => 'novo', 'novo_leito' => 'Cama 3',
            ],
        ])->assertSessionHas('success');

        $quarto = DB::table('locais')->where('local', 'Prédio Principal > Térreo > Quarto 120B')->sole();
        $leito = DB::table('locais')->where('id_quarto', $quarto->id_local)->sole();
        $this->assertDatabaseHas('locais', [
            'id_local' => $leito->id_local,
            'local' => 'Prédio Principal > Térreo > Quarto 120B > Cama 3',
            'id_quarto' => $quarto->id_local,
            'id_comodo' => $quarto->id_comodo,
            'id_complexo' => $quarto->id_complexo,
            'id_setor' => $quarto->id_setor,
            'numero' => '120B',
            'status' => false,
        ]);
        $this->assertDatabaseHas('locais', ['id_local' => $quarto->id_local, 'local' => 'Prédio Principal > Térreo > Quarto 120B', 'status' => true]);
        $this->assertDatabaseHas('locais_empresas', ['id_empresa' => $unidade->getKey(), 'id_local' => $leito->id_local]);
        $this->assertDatabaseHas('locais_opcoes', ['id_opcao' => $leito->id_leito, 'tipo' => 'leito', 'nome' => 'Cama 3']);
        $this->assertDatabaseHas('locais_opcoes', ['id_opcao' => $quarto->id_comodo, 'tipo' => 'comodo', 'nome' => 'Quarto']);
        $this->get(route('cadastros.locais'))->assertOk()->assertSeeText(['Cômodo / Ambiente', 'Leito', 'Quarto 120B > Cama 3']);
        $this->get(route('processos.gestao-rotinas'))->assertOk()
            ->assertSee('name="estrutura[id_numero]"', false)
            ->assertDontSeeText('Pertence ao quarto');
    }

    public function test_numero_de_um_comodo_interno_mantem_o_vinculo_com_o_quarto_na_edicao(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $local = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15 > Banheiro')->sole();

        $this->post(route('locais.store'), [
            'id' => $local->id_local, 'id_empresa' => $unidade->getKey(), 'status' => '0',
            'estrutura' => [
                'id_complexo' => $local->id_complexo, 'id_comodo' => $local->id_comodo, 'id_numero' => $local->id_local,
            ],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('locais', [
            'id_local' => $local->id_local, 'id_quarto' => $local->id_quarto,
            'local' => 'Vila Do Conde > Quarto 15 > Banheiro', 'numero' => '15', 'status' => false,
        ]);
    }

    public function test_usa_as_opcoes_existentes_e_atualiza_o_caminho_dos_filhos_ao_editar_o_quarto(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $quarto = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15')->sole();
        $banheiro = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15 > Banheiro')->sole();
        $leito = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15 > Cama 1')->sole();

        $this->post(route('locais.store'), [
            'id' => $quarto->id_local,
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [
                'id_complexo' => $quarto->id_complexo, 'id_comodo' => $quarto->id_comodo, 'id_numero' => 'novo', 'numero' => '15A',
            ],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('locais', ['id_local' => $quarto->id_local, 'local' => 'Vila Do Conde > Quarto 15A', 'numero' => '15A']);
        $this->assertDatabaseHas('locais', ['id_local' => $banheiro->id_local, 'id_quarto' => $quarto->id_local, 'local' => 'Vila Do Conde > Quarto 15A > Banheiro', 'numero' => '15A']);
        $this->assertDatabaseHas('locais', ['id_local' => $leito->id_local, 'id_leito' => $leito->id_leito, 'local' => 'Vila Do Conde > Quarto 15A > Cama 1', 'numero' => '15A']);
    }

    public function test_rejeita_quarto_e_setor_fora_da_hierarquia_selecionada(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $quarto = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15')->sole();
        $banheiro = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15 > Banheiro')->sole();
        $setor = DB::table('locais_opcoes')->where('tipo', 'setor')->where('nome', 'Bosque')->sole();
        $comodo = DB::table('locais_opcoes')->where('tipo', 'comodo')->where('nome', 'Banheiro')->sole();

        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(), 'estrutura' => [
                'id_complexo' => $quarto->id_complexo, 'id_setor' => $setor->id_opcao, 'id_comodo' => $comodo->id_opcao,
            ],
        ])->assertSessionHasErrors('estrutura.id_setor');

        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(), 'estrutura' => [
                'id_complexo' => $setor->id_pai, 'id_setor' => $setor->id_opcao,
                'id_numero' => $banheiro->id_local, 'id_comodo' => $comodo->id_opcao,
            ],
        ])->assertSessionHasErrors('estrutura.id_numero');

        $this->assertDatabaseCount('locais', 192);
    }

    public function test_banheiro_acessivel_do_terreo_usa_o_numero_cadastrado_no_proprio_ambiente(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $local = DB::table('locais')->where('local', 'Prédio Principal > Térreo > Banheiro Acessível 114')->sole();

        $this->get(route('cadastros.locais'))->assertOk()->assertViewHas('opcoesLocais', function (array $opcoes) use ($local, $unidade): bool {
            $numeros = $opcoes['numeros']->where('id_empresa', $unidade->getKey())
                ->where('id_complexo', $local->id_complexo)->where('id_setor', $local->id_setor)->where('id_comodo', $local->id_comodo);

            return $numeros->pluck('numero')->all() === ['114'];
        });
        $this->post(route('locais.store'), [
            'id' => $local->id_local, 'id_empresa' => $unidade->getKey(), 'status' => '0',
            'estrutura' => [
                'id_complexo' => $local->id_complexo, 'id_setor' => $local->id_setor,
                'id_comodo' => $local->id_comodo, 'id_numero' => $local->id_local,
            ],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('locais', [
            'id_local' => $local->id_local, 'local' => 'Prédio Principal > Térreo > Banheiro Acessível 114',
            'id_quarto' => null, 'numero' => '114', 'status' => false,
        ]);
    }

    public function test_rejeita_selecionar_numero_de_outro_ambiente_no_mesmo_pavimento(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $banheiro = DB::table('locais')->where('local', 'Prédio Principal > Térreo > Banheiro Acessível 114')->sole();
        $quarto = DB::table('locais')->where('local', 'Prédio Principal > Térreo > Quarto 109B')->sole();

        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [
                'id_complexo' => $banheiro->id_complexo, 'id_setor' => $banheiro->id_setor,
                'id_comodo' => $banheiro->id_comodo, 'id_numero' => $quarto->id_local,
            ],
        ])->assertSessionHasErrors(['estrutura.id_numero' => 'Selecione um número cadastrado para o ambiente e pavimento escolhidos.']);

        $this->assertDatabaseCount('locais', 192);
    }

    public function test_leito_exige_quarto_e_o_mesmo_caminho_nao_pode_ser_repetido(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $leito = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15 > Cama 1')->sole();
        $estrutura = ['id_complexo' => $leito->id_complexo, 'id_comodo' => $leito->id_comodo, 'id_leito' => $leito->id_leito];

        $this->post(route('locais.store'), ['id_empresa' => $unidade->getKey(), 'estrutura' => $estrutura])
            ->assertSessionHasErrors(['estrutura.id_numero' => 'Selecione ou adicione o número do quarto para cadastrar o leito.']);
        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [...$estrutura, 'id_numero' => $leito->id_quarto, 'id_leito' => 'novo', 'novo_leito' => '  CAMÁ 1  '],
        ])->assertSessionHasErrors('estrutura.id_leito');

        $this->assertDatabaseCount('locais', 192);
        $this->assertSame(2, DB::table('locais_opcoes')->where('tipo', 'leito')->count());
    }

    public function test_numero_do_quarto_existente_limita_os_leitos_e_impede_duplicar_o_quarto(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $quarto = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 15')->sole();
        $outroQuarto = DB::table('locais')->where('local', 'Vila Do Conde > Quarto 1')->sole();
        $camas = DB::table('locais_opcoes')->where('tipo', 'leito')->orderBy('nome')->pluck('id_opcao')->all();
        $estrutura = ['id_complexo' => $quarto->id_complexo, 'id_comodo' => $quarto->id_comodo, 'id_numero' => $quarto->id_local];

        $this->get(route('cadastros.locais'))->assertOk()->assertViewHas('opcoesLocais', fn (array $opcoes): bool => $opcoes['leitosPorQuarto']->has($quarto->id_local)
            && count(array_intersect($camas, $opcoes['leitosPorQuarto']->get($quarto->id_local))) === 2
            && ! $opcoes['leitosPorQuarto']->has($outroQuarto->id_local));
        $this->post(route('locais.store'), ['id_empresa' => $unidade->getKey(), 'estrutura' => $estrutura])
            ->assertSessionHasErrors('estrutura.id_numero');
        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [...$estrutura, 'id_leito' => 'novo', 'novo_leito' => 'Cama 3'],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('locais', ['local' => 'Vila Do Conde > Quarto 15 > Cama 3', 'id_quarto' => $quarto->id_local, 'numero' => '15']);
        $this->assertDatabaseCount('locais', 193);
    }

    public function test_operador_pode_usar_complexos_e_setores_apenas_ja_cadastrados(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $complexo = DB::table('locais_opcoes')->where('nome', 'Vila Do Conde')->sole();

        $this->get(route('cadastros.locais'))->assertOk()
            ->assertDontSee('data-local-novo="complexo"', false)->assertDontSee('data-local-novo="setor"', false);
        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [
                'id_complexo' => 'novo', 'novo_complexo' => 'Complexo restrito', 'id_comodo' => 'novo', 'novo_comodo' => 'Espaço',
            ],
        ])->assertForbidden();
        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [
                'id_complexo' => $complexo->id_opcao, 'id_setor' => 'novo', 'novo_setor' => 'Pavimento restrito',
                'id_comodo' => 'novo', 'novo_comodo' => 'Espaço',
            ],
        ])->assertForbidden();

        $this->assertDatabaseMissing('locais_opcoes', ['nome' => 'Complexo restrito']);
        $this->assertDatabaseMissing('locais_opcoes', ['nome' => 'Pavimento restrito']);
        $this->assertDatabaseCount('locais', 192);
    }

    public function test_administrador_pode_adicionar_complexo_e_pavimento(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar(User::LOGIN_ADMIN, $unidade);

        $this->get(route('cadastros.locais'))->assertOk()
            ->assertSee('data-local-novo="complexo"', false)->assertSee('data-local-novo="setor"', false);
        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [
                'id_complexo' => 'novo', 'novo_complexo' => 'Complexo novo',
                'id_setor' => 'novo', 'novo_setor' => 'Pavimento novo',
                'id_comodo' => 'novo', 'novo_comodo' => 'Espaço',
            ],
        ])->assertSessionHas('success');

        $local = DB::table('locais')->sole();
        $this->assertDatabaseHas('locais', ['local' => 'Complexo novo > Pavimento novo > Espaço']);
        $this->assertDatabaseHas('locais_opcoes', ['id_opcao' => $local->id_complexo, 'tipo' => 'complexo', 'nome' => 'Complexo novo']);
        $this->assertDatabaseHas('locais_opcoes', [
            'id_opcao' => $local->id_setor, 'id_pai' => $local->id_complexo, 'tipo' => 'setor', 'nome' => 'Pavimento novo',
        ]);
    }

    public function test_seletor_rejeita_valor_que_nao_seja_um_identificador_ou_nova_opcao(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);

        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => ['id_complexo' => ['id' => 1], 'id_comodo' => 'novo', 'novo_comodo' => 'Sala'],
        ])->assertSessionHasErrors(['estrutura.id_complexo' => 'Selecione ou adicione uma opção válida.']);

        $this->assertDatabaseEmpty('locais');
        $this->assertDatabaseEmpty('locais_opcoes');
    }

    #[TestWith(['Apartamento'])]
    #[TestWith(['Banheiros'])]
    #[TestWith(['Sala de Convivência'])]
    #[TestWith(['Varanda /Area De Serviço'])]
    public function test_aceita_numero_nos_ambientes_habilitados(string $comodo): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar(User::LOGIN_ADMIN, $unidade);

        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [
                'id_complexo' => 'novo', 'novo_complexo' => 'Complexo central',
                'id_comodo' => 'novo', 'novo_comodo' => $comodo, 'id_numero' => 'novo', 'numero' => '2A',
            ],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('locais', ['local' => 'Complexo central > '.$comodo.' 2A', 'numero' => '2A']);
    }

    public function test_rejeita_numero_em_ambiente_fora_das_categorias_definidas(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar(User::LOGIN_ADMIN, $unidade);

        $this->post(route('locais.store'), [
            'id_empresa' => $unidade->getKey(),
            'estrutura' => [
                'id_complexo' => 'novo', 'novo_complexo' => 'Complexo central',
                'id_comodo' => 'novo', 'novo_comodo' => 'Corredor Quartos Térreo', 'id_numero' => 'novo', 'numero' => '2A',
            ],
        ])->assertSessionHasErrors(['estrutura.id_numero' => 'O número está disponível para quartos, apartamentos, banheiros, salas e varandas.']);

        $this->assertDatabaseEmpty('locais');
        $this->assertDatabaseEmpty('locais_opcoes');
    }

    public function test_preserva_numero_historico_quando_a_edicao_mantem_o_mesmo_ambiente(): void
    {
        $unidade = $this->unidadeGardenVille();
        $this->entrar('operador-locais', $unidade);
        $this->seed(GardenVilleLocaisSeeder::class);
        $local = DB::table('locais')->where('local', 'Prédio Principal > Térreo > Corredor Quartos Térreo')->sole();
        $nome = 'Prédio Principal > Térreo > Corredor Quartos Térreo 2';
        DB::table('locais')->where('id_local', $local->id_local)->update(['local' => $nome, 'numero' => '2']);

        $this->post(route('locais.store'), [
            'id' => $local->id_local, 'id_empresa' => $unidade->getKey(), 'status' => '0',
            'estrutura' => ['id_complexo' => $local->id_complexo, 'id_setor' => $local->id_setor, 'id_comodo' => $local->id_comodo],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('locais', ['id_local' => $local->id_local, 'local' => $nome, 'numero' => '2', 'status' => false]);
    }

    public function test_carga_da_garden_ville_mantem_historico_e_pode_ser_reexecutada(): void
    {
        $unidade = $this->unidadeGardenVille();
        $id = DB::table('locais')->insertGetId(['local' => 'Bloco histórico', 'status' => false], 'id_local');
        DB::table('locais_empresas')->insert(['id_local' => $id, 'id_empresa' => $unidade->getKey()]);

        $this->seed(GardenVilleLocaisSeeder::class);
        $quarto = DB::table('locais')->where('local', 'Prédio Principal > Térreo > Quarto 109B')->sole();
        DB::table('locais')->where('id_local', $quarto->id_local)->update(['status' => false]);
        $this->seed(GardenVilleLocaisSeeder::class);

        $this->assertDatabaseCount('locais', 193);
        $this->assertDatabaseCount('locais_empresas', 193);
        $this->assertDatabaseHas('locais', ['id_local' => $id, 'local' => 'Bloco histórico', 'id_complexo' => null, 'status' => false]);
        $this->assertDatabaseHas('locais', ['id_local' => $quarto->id_local, 'numero' => '109B', 'status' => false]);
        $this->assertDatabaseHas('locais', [
            'local' => 'Prédio Principal > Térreo > Quarto 109B > Banheiro',
            'id_quarto' => $quarto->id_local,
            'numero' => '109B',
            'id_leito' => null,
        ]);
        $this->assertSame(5, DB::table('locais')->whereNotNull('id_leito')->count());
        $this->assertSame(66, DB::table('locais')->whereNotNull('id_quarto')->count());
    }

    private function unidadeGardenVille(): Empresa
    {
        return Empresa::where('empresa', 'Garden Ville')->sole();
    }

    private function entrar(string $login, Empresa ...$unidades): void
    {
        $dados = User::factory()->raw(['usuario' => 'Responsável', 'username' => $login, 'status' => true]);
        $usuario = User::create(Arr::only($dados, ['usuario', 'username', 'password', 'status']));
        foreach ($unidades as $unidade) {
            $usuario->empresas()->attach($unidade, ['empresa_nome' => $unidade->empresa]);
        }

        $this->actingAs($usuario);
    }
}
