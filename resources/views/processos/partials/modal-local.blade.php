@php
    $camposLocal = [
        'complexo' => ['Complexo', 'Selecione um complexo', 'Adicionar complexo', 'Nome do complexo'],
        'setor' => ['Setor / Pavimento', 'Nenhum (direto no complexo)', 'Adicionar setor / pavimento', 'Nome do setor / pavimento'],
        'comodo' => ['Cômodo / Ambiente', 'Selecione um cômodo / ambiente', 'Adicionar cômodo / ambiente', 'Nome do cômodo / ambiente'],
        'numero' => ['Número', 'Sem número', 'Adicionar número', 'Novo número'],
        'leito' => ['Leito', 'Nenhum', 'Adicionar leito', 'Nome do leito'],
    ];
    $classeCampoLocal = 'min-h-11 w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-[#193b50] focus:outline-none focus:ring-1 focus:ring-[#193b50] disabled:bg-slate-50 disabled:text-slate-600';
    $classeRotuloLocal = 'mb-1.5 block text-xs font-bold uppercase tracking-wider text-[#1e2d3d]';
    $errosLocal = old('formulario_local') === '1' ? $errors->all() : [];
@endphp

<dialog id="localModal" aria-labelledby="modalTituloLocal"
        class="fixed inset-0 m-auto max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-xl overflow-y-auto rounded-3xl bg-white p-0 text-[#1e2d3d] shadow-2xl backdrop:bg-black/50">
    <div class="relative grid gap-5 p-5 sm:p-7">
        <button type="button" data-local-fechar aria-label="Fechar cadastro de local"
                class="absolute right-4 top-4 inline-flex size-9 items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-800">
            <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
        </button>

        <header class="pr-10">
            <h2 id="modalTituloLocal" class="text-2xl font-bold">Novo local</h2>
            <p class="text-sm text-slate-600">Informe os dados do local da unidade.</p>
        </header>

        @if ($errosLocal)
            <div data-local-erros role="alert" class="rounded-xl border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-800">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errosLocal as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="formLocal" action="{{ route('locais.store') }}" method="POST" class="grid gap-4 sans-text">
            @csrf
            <input type="hidden" name="formulario_local" value="1">
            <input type="hidden" name="id">
            <input type="hidden" name="local_compartilhado">

            <div class="grid gap-4 sm:grid-cols-2">
                <x-unidades-cadastro id="unidadeLocal" :empresas="$empresas" :padrao="$unidadePadrao" />
                <x-situacao-cadastro id="situacaoLocal" />
            </div>

            <div data-local-legado hidden>
                <label for="nome_local" class="{{ $classeRotuloLocal }}">Nome do local</label>
                <input type="text" name="nome_local" id="nome_local" maxlength="100" class="{{ $classeCampoLocal }}">
                <button type="button" data-local-estruturar class="mt-2 text-sm font-semibold text-[#193b50] hover:underline">Preencher hierarquia</button>
            </div>

            <fieldset data-local-estrutura>
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(10rem,0.65fr)]">
                    @foreach ($camposLocal as $tipo => [$rotulo, $vazio, $adicionar, $rotuloNovo])
                        @php($podeAdicionar = $opcoesLocais['podeCriarEstrutura'] || ! in_array($tipo, ['complexo', 'setor'], true))
                        <div data-local-grupo="{{ $tipo }}" @class(['min-w-0', 'sm:col-span-2' => $tipo !== 'numero']) @if (in_array($tipo, ['numero', 'leito'], true)) hidden @endif>
                            <label for="local_{{ $tipo }}" class="{{ $classeRotuloLocal }}">
                                {{ $rotulo }}
                                @if (in_array($tipo, ['setor', 'numero', 'leito'], true))
                                    <span class="font-normal normal-case text-slate-500">(opcional)</span>
                                @endif
                            </label>
                            <select id="local_{{ $tipo }}" name="estrutura[id_{{ $tipo }}]" data-local-campo="{{ $tipo }}"
                                    data-vazio="{{ $vazio }}" class="{{ $classeCampoLocal }}"
                                    @if ($podeAdicionar) data-adicionar="{{ $adicionar }}" @endif>
                                <option value="">{{ $vazio }}</option>
                            </select>
                            @if ($podeAdicionar)
                                <div data-local-novo="{{ $tipo }}" class="mt-2" hidden>
                                    <label for="local_novo_{{ $tipo }}" class="{{ $classeRotuloLocal }}">{{ $rotuloNovo }}</label>
                                    <input id="local_novo_{{ $tipo }}" name="estrutura[{{ $tipo === 'numero' ? 'numero' : 'novo_'.$tipo }}]" type="text"
                                           maxlength="{{ $tipo === 'numero' ? 30 : 100 }}" class="{{ $classeCampoLocal }}" data-sem-title-case disabled>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid gap-1.5">
                <p id="rotuloPreviaLocal" class="text-xs font-bold uppercase tracking-wider text-emerald-900">Prévia do local geral</p>
                <output id="previaLocal" aria-labelledby="rotuloPreviaLocal" aria-live="polite"
                        class="block rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm break-words text-emerald-950"></output>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-1">
                <button type="button" data-local-fechar class="rounded-xl border border-gray-300 py-3 text-sm font-bold transition hover:bg-slate-50">Cancelar</button>
                <button type="submit" class="rounded-xl bg-[#1e2d3d] py-3 text-sm font-bold text-white transition hover:bg-[#29475f]">Salvar</button>
            </div>
        </form>
    </div>
</dialog>

<script>
    (() => {
        const modal = document.getElementById('localModal');
        const formulario = document.getElementById('formLocal');
        const dadosLocais = @js($opcoesLocais);
        const unidadePadrao = @js($unidadePadrao);
        const unidade = formulario.elements.id_empresa;
        const legado = formulario.querySelector('[data-local-legado]');
        const estrutura = formulario.querySelector('[data-local-estrutura]');
        const nomeLegado = formulario.elements.nome_local;
        const estruturaCampos = Object.fromEntries([...estrutura.querySelectorAll('[data-local-campo]')].map(
            campo => [campo.dataset.localCampo, campo]
        ));
        const camposNovos = Object.fromEntries([...estrutura.querySelectorAll('[data-local-novo]')].map(
            grupo => [grupo.dataset.localNovo, { grupo, input: grupo.querySelector('input') }]
        ));
        const grupoComodo = estrutura.querySelector('[data-local-grupo="comodo"]');
        const grupoNumero = estrutura.querySelector('[data-local-grupo="numero"]');
        const grupoLeito = estrutura.querySelector('[data-local-grupo="leito"]');
        const padraoAmbienteComNumero = new RegExp(dadosLocais.padraoAmbienteComNumero);
        const ordemDeNumeros = new Intl.Collator('pt-BR', { numeric: true });
        let numeroOriginal = '';
        let referenciaDoNumero;

        const texto = valor => String(valor ?? '').trim().replace(/\s+/g, ' ');
        const normalizarComodo = nome => texto(nome).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

        function preencherCampo(tipo, opcoes, valor, habilitado, obrigatorio = false) {
            const campo = estruturaCampos[tipo];
            const novo = camposNovos[tipo];
            const vazio = tipo === 'complexo' && habilitado && !novo && !opcoes.length ? 'Nenhum complexo cadastrado' : campo.dataset.vazio;
            campo.replaceChildren(new Option(vazio, ''));
            if (habilitado) {
                if (novo) {
                    campo.add(new Option('+ ' + campo.dataset.adicionar, 'novo'));
                }
                for (const opcao of opcoes) {
                    campo.add(new Option(opcao.nome, opcao.id));
                }
            }
            campo.value = [...campo.options].some(opcao => opcao.value === String(valor)) ? String(valor) : '';
            campo.disabled = !habilitado;
            campo.required = habilitado && obrigatorio;
            if (novo) {
                novo.grupo.hidden = campo.value !== 'novo';
                novo.input.disabled = novo.grupo.hidden;
                novo.input.required = !novo.grupo.hidden;
            }

            return campo.value;
        }

        function nomeDoCampo(tipo) {
            const campo = estruturaCampos[tipo];
            return campo.value === 'novo' ? texto(camposNovos[tipo].input.value) : campo.value ? campo.selectedOptions[0].text : '';
        }

        function atualizarPrevia() {
            const comodo = nomeDoCampo('comodo');
            const numero = referenciaDoNumero?.numero ?? (estruturaCampos.numero.value === 'novo' ? texto(camposNovos.numero.input.value) : '');
            const comodoNumerado = [comodo, numero].filter(Boolean).join(' ');
            const idQuarto = referenciaDoNumero?.id_quarto;
            const quarto = idQuarto ? dadosLocais.numeros.find(
                opcao => String(opcao.id) === String(idQuarto) && String(opcao.id_empresa) === unidade.value
            ) : null;
            const partes = legado.hidden ? [
                nomeDoCampo('complexo'), nomeDoCampo('setor'),
                quarto && [quarto.comodo, quarto.numero].filter(Boolean).join(' '),
                quarto ? comodo : comodoNumerado, nomeDoCampo('leito'),
            ] : [texto(nomeLegado.value)];
            modal.querySelector('#previaLocal').textContent = partes.filter(Boolean).join(' › ') || 'Preencha os campos do local.';
        }

        function atualizarSeletores(valores = {}) {
            const selecao = tipo => valores['id_' + tipo] ?? estruturaCampos[tipo].value;
            const opcoes = dadosLocais.opcoes.filter(opcao => String(opcao.id_empresa) === unidade.value);
            const doTipo = tipo => opcoes.filter(opcao => opcao.tipo === tipo);
            const complexo = preencherCampo('complexo', doTipo('complexo'), selecao('complexo'), Boolean(unidade.value), true);
            const setor = preencherCampo('setor', doTipo('setor').filter(opcao => String(opcao.id_pai) === complexo), selecao('setor'), Boolean(complexo));
            const comodos = doTipo('comodo');
            const escolhaComodo = preencherCampo('comodo', comodos, selecao('comodo'), Boolean(complexo), true);
            const comodo = nomeDoCampo('comodo');
            const comodoNormalizado = normalizarComodo(comodo);
            const comodoEhQuarto = comodoNormalizado === 'quarto';
            const idComodo = escolhaComodo === 'novo'
                ? comodos.find(opcao => normalizarComodo(opcao.nome) === comodoNormalizado)?.id : escolhaComodo;
            const mostrarNumero = padraoAmbienteComNumero.test(comodoNormalizado);
            grupoNumero.hidden = !mostrarNumero;
            grupoComodo.classList.toggle('sm:col-span-2', !mostrarNumero);
            if (!mostrarNumero) {
                camposNovos.numero.input.value = '';
            }
            const idEdicao = formulario.elements.id.value;
            const numeros = dadosLocais.numeros.filter(entrada =>
                String(entrada.id_empresa) === unidade.value && String(entrada.id_complexo) === complexo
                && String(entrada.id_setor ?? '') === setor && String(entrada.id_comodo) === String(idComodo)
                && (!comodoEhQuarto || entrada.id_quarto === null)
                && (Number(entrada.status) || String(entrada.id) === numeroOriginal)
            );
            const opcoesDeNumero = numeros.map(entrada => ({
                id: entrada.id,
                nome: (entrada.numero ?? 'Sem número') + (entrada.id_quarto === null ? '' : ' (Quarto)') + (Number(entrada.status) ? '' : ' (inativo)'),
            })).sort((a, b) => ordemDeNumeros.compare(a.nome, b.nome));
            const idNumero = preencherCampo('numero', opcoesDeNumero, selecao('numero'), mostrarNumero);
            referenciaDoNumero = numeros.find(entrada => String(entrada.id) === idNumero);

            const numeroInformado = referenciaDoNumero || (idNumero === 'novo' && texto(camposNovos.numero.input.value));
            const mostrarLeitos = comodoEhQuarto && Boolean(numeroInformado) && idNumero !== idEdicao;
            const leitos = new Set((dadosLocais.leitosPorQuarto[idNumero] ?? []).map(String));
            grupoLeito.hidden = !mostrarLeitos;
            preencherCampo('leito', doTipo('leito').filter(opcao => leitos.has(String(opcao.id))), selecao('leito'), mostrarLeitos);
            atualizarPrevia();
        }

        function alternarEstrutura(usarEstrutura) {
            legado.hidden = usarEstrutura;
            nomeLegado.disabled = usarEstrutura;
            nomeLegado.required = !usarEstrutura;
            estrutura.hidden = !usarEstrutura;
            estrutura.disabled = !usarEstrutura;
            atualizarPrevia();
        }

        window.abrirModalLocal = (dados = {}, restaurar = false) => {
            formulario.reset();
            formulario.elements.id.value = dados.id ?? '';
            const compartilhado = dados.compartilhado || (dados.unidades?.length ?? 0) > 1;
            formulario.elements.local_compartilhado.value = compartilhado ? '1' : '';
            unidade.value = dados.id_empresa ?? dados.unidades?.[0] ?? unidadePadrao ?? '';
            formulario.elements.status.value = dados.status ?? '1';
            nomeLegado.value = dados.nome ?? '';
            const valores = dados.estrutura ?? {};
            numeroOriginal = String(valores.id_numero ?? '');
            for (const [tipo, { input }] of Object.entries(camposNovos)) {
                input.value = valores[tipo === 'numero' ? 'numero' : 'novo_' + tipo] ?? '';
            }
            const erro = modal.querySelector('[data-local-erros]');
            if (erro) {
                erro.hidden = !restaurar;
            }
            modal.querySelector('#modalTituloLocal').textContent = dados.id ? 'Editar local' : 'Novo local';
            modal.querySelector('[data-local-estruturar]').hidden = compartilhado;
            alternarEstrutura(!dados.id || Boolean(dados.estrutura));
            atualizarSeletores(Object.fromEntries(Object.keys(estruturaCampos).map(tipo => [
                'id_' + tipo, valores['id_' + tipo] ?? '',
            ])));
            modal.showModal();
        };

        formulario.addEventListener('change', evento => {
            if (evento.target === unidade) {
                for (const campo of Object.values(estruturaCampos)) {
                    campo.value = '';
                }
                for (const { input } of Object.values(camposNovos)) {
                    input.value = '';
                }
                atualizarSeletores();
            }
            const tipo = evento.target.dataset.localCampo;
            if (tipo) {
                atualizarSeletores();
                const novo = camposNovos[tipo]?.input;
                if (novo && !novo.disabled) {
                    novo.focus();
                }
            }
        });
        formulario.addEventListener('input', evento => {
            if (evento.target === camposNovos.comodo.input || evento.target === camposNovos.numero.input) {
                atualizarSeletores();
            } else if (evento.target.tagName === 'INPUT') {
                atualizarPrevia();
            }
        });
        modal.querySelectorAll('[data-local-fechar]').forEach(botao => botao.addEventListener('click', () => modal.close()));
        modal.addEventListener('click', evento => {
            if (evento.target === modal) {
                modal.close();
            }
        });
        modal.querySelector('[data-local-estruturar]').addEventListener('click', () => {
            alternarEstrutura(true);
            estruturaCampos.complexo.focus();
        });
        @if ($errosLocal)
            abrirModalLocal(@js([
                'id' => old('id'),
                'status' => old('status'),
                'id_empresa' => old('id_empresa'),
                'nome' => old('nome_local'),
                'compartilhado' => old('local_compartilhado') === '1',
                'estrutura' => old('estrutura'),
            ]), true);
        @endif
    })();
</script>
