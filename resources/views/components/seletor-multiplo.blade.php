@props(['id', 'name', 'rotulo', 'placeholder', 'mensagemVazia', 'disabled' => false, 'maiusculo' => false])

<div id="{{ $id }}" {{ $attributes }}>
    <label id="{{ $id }}-rotulo" for="{{ $id }}-campo" @class(['mb-2 block text-xs font-bold text-[#1e2d3d]', 'tracking-wider uppercase' => $maiusculo])>{{ $rotulo }}</label>
    <select id="{{ $id }}-campo" name="{{ $name }}" multiple size="3" @disabled($disabled)
            class="w-full rounded-xl border border-[#e8d6bf] bg-white px-3 py-2 text-sm text-[#17384b]">
        {{ $slot }}
    </select>
    <div data-interface-multipla class="hidden">
        <button type="button" id="{{ $id }}-botao" aria-expanded="false" aria-controls="{{ $id }}-lista"
                aria-labelledby="{{ $id }}-rotulo {{ $id }}-resumo"
                class="flex min-h-11 w-full min-w-0 items-center justify-between gap-3 rounded-xl border border-[#e8d6bf] bg-white px-4 py-2.5 text-left text-sm text-[#17384b] outline-none focus-visible:ring-2 focus-visible:ring-[#17384b]/30 aria-expanded:border-[#17384b]">
            <span id="{{ $id }}-resumo" data-resumo-multiplo class="min-w-0 truncate">{{ $placeholder }}</span>
            <i data-seta-dropdown class="fa-solid fa-chevron-down shrink-0 text-xs transition-transform" aria-hidden="true"></i>
        </button>
        <div data-marcadores-multiplos class="mt-2 flex flex-wrap gap-1.5 empty:hidden"></div>
        <div id="{{ $id }}-lista" role="group" aria-labelledby="{{ $id }}-rotulo"
             class="mt-2 hidden max-h-56 overflow-y-auto rounded-xl border border-[#e8d6bf] bg-white shadow-sm"></div>
    </div>
    <template data-modelo-opcao>
        <label class="flex min-w-0 cursor-pointer items-center justify-between gap-3 px-4 py-2.5 text-sm text-[#17384b] hover:bg-[#f9f7f2] has-[:checked]:bg-[#edf1f2] has-[:checked]:font-semibold">
            <span data-texto-opcao class="min-w-0 break-words"></span>
            <input type="checkbox" class="h-5 w-5 shrink-0 cursor-pointer accent-[#17384b]">
        </label>
    </template>
    <template data-modelo-marcador>
        <button type="button" class="inline-flex min-h-7 max-w-full items-center gap-2 rounded-full border border-[#e8d6bf] bg-[#f9f7f2] px-3 py-1 text-xs font-semibold text-[#17384b] hover:bg-[#f0ebe2] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#17384b]">
            <span data-texto-opcao class="min-w-0 break-words"></span>
            <i class="fa-solid fa-xmark shrink-0" aria-hidden="true"></i>
        </button>
    </template>
    <template data-modelo-lista-vazia>
        <p class="px-4 py-3 text-sm text-[#536b7b]">{{ $mensagemVazia }}</p>
    </template>
</div>

@once
    <script>
        function configurarDropdown(seletor) {
            const botao = seletor.querySelector('button[aria-controls]');
            const lista = document.getElementById(botao.getAttribute('aria-controls'));
            const seta = botao.querySelector('[data-seta-dropdown]');

            function definirAberto(aberto) {
                lista.classList.toggle('hidden', !aberto);
                seta.classList.toggle('rotate-180', aberto);
                botao.setAttribute('aria-expanded', String(aberto));
            }

            function fecharAoSair(event) {
                if (!lista.classList.contains('hidden') && !seletor.contains(event.target)) {
                    definirAberto(false);
                }
            }

            botao.addEventListener('click', () => definirAberto(lista.classList.contains('hidden')));
            document.addEventListener('pointerdown', fecharAoSair, true);
            document.addEventListener('focusin', fecharAoSair);
            seletor.addEventListener('keydown', event => {
                if (event.key === 'Escape' && !lista.classList.contains('hidden')) {
                    event.preventDefault();
                    definirAberto(false);
                    botao.focus();
                }
            });

            return { botao, lista, definirAberto };
        }

        function configurarSeletorMultiplo(componente) {
            const campo = componente.querySelector('select');
            const interfaceMultipla = componente.querySelector('[data-interface-multipla]');
            const { botao, lista, definirAberto } = configurarDropdown(interfaceMultipla);
            const resumo = componente.querySelector('[data-resumo-multiplo]');
            const placeholder = resumo.textContent;
            const marcadores = componente.querySelector('[data-marcadores-multiplos]');
            const modeloOpcao = componente.querySelector('[data-modelo-opcao]').content.firstElementChild;
            const modeloMarcador = componente.querySelector('[data-modelo-marcador]').content.firstElementChild;
            const modeloListaVazia = componente.querySelector('[data-modelo-lista-vazia]').content.firstElementChild;
            const estaDisponivel = opcao => opcao.value && !opcao.disabled;

            function opcoesSelecionadas() {
                return [...campo.selectedOptions].filter(estaDisponivel);
            }

            function atualizarMarcadores() {
                const selecionadas = opcoesSelecionadas();
                const nomes = selecionadas.map(opcao => opcao.text).join(', ');
                resumo.textContent = nomes || placeholder;
                botao.title = nomes;
                marcadores.replaceChildren(...selecionadas.map(opcao => {
                    const marcador = modeloMarcador.cloneNode(true);
                    marcador.querySelector('[data-texto-opcao]').textContent = opcao.text;
                    marcador.setAttribute('aria-label', 'Remover ' + opcao.text);
                    marcador.addEventListener('click', () => {
                        opcao.selected = false;
                        atualizar();
                        botao.focus();
                    });
                    return marcador;
                }));
            }

            function atualizar() {
                const opcoes = [...campo.options].filter(estaDisponivel);
                lista.replaceChildren(...opcoes.map(opcao => {
                    const item = modeloOpcao.cloneNode(true);
                    const checkbox = item.querySelector('input');
                    item.querySelector('[data-texto-opcao]').textContent = opcao.text;
                    checkbox.value = opcao.value;
                    checkbox.checked = opcao.selected;
                    checkbox.addEventListener('change', () => {
                        opcao.selected = checkbox.checked;
                        atualizarMarcadores();
                    });
                    return item;
                }));

                if (opcoes.length === 0) {
                    lista.append(modeloListaVazia.cloneNode(true));
                }

                atualizarMarcadores();
            }

            componente.querySelector('label').htmlFor = botao.id;
            campo.classList.add('hidden');
            interfaceMultipla.classList.remove('hidden');
            atualizar();

            return { campo, atualizar, definirAberto, opcoesSelecionadas };
        }
    </script>
@endonce
