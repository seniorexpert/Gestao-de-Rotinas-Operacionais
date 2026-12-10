{{--
    Foto do(a) morador(a), consultada na mesma API usada no cadastro de rotina.

    Uso: <x-foto-morador :nome="$execucao->morador" class="h-10 w-10" />
    Para trocar o morador via JavaScript: window.carregarFotoMorador(elemento, nome).
    Sem morador, o elemento fica oculto; sem foto, mostra as iniciais.
--}}
@props(['nome' => null])

<span data-foto-morador="{{ $nome }}" aria-hidden="true"
      {{ $attributes->class('hidden shrink-0 items-center justify-center overflow-hidden rounded-xl border border-[#d3ae74]/35 bg-[#f4f1ea] text-xs font-bold text-[#1e2d3d]') }}></span>

@once
    <script>
        (function () {
            const SEM_MORADOR = ['', 'Não informado', 'Nenhum (Tarefa Geral)'];
            const fotos = new Map();

            function iniciais(nome) {
                return nome.split(/\s+/).filter(Boolean).map(parte => parte[0]).slice(0, 2).join('').toUpperCase();
            }

            function buscarFoto(nome) {
                if (!fotos.has(nome)) {
                    fotos.set(nome, fetch(`https://adm.gestaoseniorexpert.com.br/consulta_foto_morador.php/${encodeURIComponent(nome)}`)
                        .then(resposta => resposta.json())
                        .then(dados => {
                            const foto = Array.isArray(dados) && typeof dados[0] === 'string' ? dados[0] : '';
                            if (!foto) return null;
                            return foto.startsWith('http') || foto.startsWith('data:image') ? foto : `data:image/jpeg;base64,${foto}`;
                        })
                        .catch(() => null));
                }
                return fotos.get(nome);
            }

            window.carregarFotoMorador = function (elemento, nome) {
                if (!elemento) return;
                nome = (nome || '').trim();
                elemento.dataset.fotoMorador = nome;
                elemento.replaceChildren();

                const visivel = !SEM_MORADOR.includes(nome);
                elemento.classList.toggle('hidden', !visivel);
                elemento.classList.toggle('flex', visivel);
                if (!visivel) return;

                elemento.textContent = iniciais(nome);
                buscarFoto(nome).then(src => {
                    if (!src || elemento.dataset.fotoMorador !== nome) return;
                    const imagem = document.createElement('img');
                    imagem.src = src;
                    imagem.alt = '';
                    imagem.className = 'h-full w-full object-cover';
                    imagem.onerror = () => { elemento.textContent = iniciais(nome); };
                    elemento.replaceChildren(imagem);
                });
            };

            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('[data-foto-morador]').forEach(elemento => {
                    window.carregarFotoMorador(elemento, elemento.dataset.fotoMorador);
                });
            });
        })();
    </script>
@endonce
