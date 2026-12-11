<?php

namespace App\Http\Controllers;

use App\Services\CadastroLocais;
use App\Services\TextoEmTitulo;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaisController extends Controller
{
    public function store(Request $request, CadastroLocais $locais): RedirectResponse
    {
        TextoEmTitulo::naRequisicao($request, 'nome_local');
        $opcao = static function (string $atributo, mixed $valor, Closure $falhar): void {
            if ($valor !== 'novo' && (
                (! is_int($valor) && ! is_string($valor)) || filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            )) {
                $falhar('Selecione ou adicione uma opção válida.');
            }
        };
        $nome = ['nullable', 'string', 'max:100', 'not_regex:/[>\p{Cc}]/u'];
        $numero = ['nullable', 'string', 'max:30', 'not_regex:/[>\p{Cc}]/u'];

        $dados = $request->validate([
            'id' => 'nullable|integer|min:1',
            'nome_local' => ['required_without:estrutura', 'nullable', 'string', 'max:100'],
            'id_empresa' => ['required', 'integer', 'min:1'],
            'status' => ['sometimes', 'boolean'],
            'estrutura' => ['sometimes', 'required', 'array:id_complexo,novo_complexo,id_setor,novo_setor,id_comodo,novo_comodo,id_numero,numero,id_leito,novo_leito'],
            'estrutura.id_complexo' => ['required_with:estrutura', 'nullable', $opcao],
            'estrutura.id_setor' => ['nullable', $opcao],
            'estrutura.id_comodo' => ['required_with:estrutura', 'nullable', $opcao],
            'estrutura.id_numero' => ['nullable', $opcao],
            'estrutura.id_leito' => ['nullable', $opcao],
            'estrutura.numero' => ['required_if:estrutura.id_numero,novo', ...$numero],
            'estrutura.novo_complexo' => ['required_if:estrutura.id_complexo,novo', ...$nome],
            'estrutura.novo_setor' => ['required_if:estrutura.id_setor,novo', ...$nome],
            'estrutura.novo_comodo' => ['required_if:estrutura.id_comodo,novo', ...$nome],
            'estrutura.novo_leito' => ['required_if:estrutura.id_leito,novo', ...$nome],
        ], [
            'id_empresa.required' => 'Selecione uma unidade.',
            'estrutura.id_complexo.required_with' => 'Selecione ou adicione um complexo.',
            'estrutura.id_comodo.required_with' => 'Selecione ou adicione um cômodo / ambiente.',
            'estrutura.numero.required_if' => 'Informe o número do local.',
            'estrutura.*.not_regex' => 'Use um texto sem quebras de linha nem o separador >.',
        ], [
            'estrutura.id_complexo' => 'complexo',
            'estrutura.id_setor' => 'setor / pavimento',
            'estrutura.id_comodo' => 'cômodo / ambiente',
            'estrutura.id_numero' => 'número',
            'estrutura.id_leito' => 'leito',
            'estrutura.numero' => 'número',
            'estrutura.novo_complexo' => 'nome do complexo',
            'estrutura.novo_setor' => 'nome do setor / pavimento',
            'estrutura.novo_comodo' => 'nome do cômodo / ambiente',
            'estrutura.novo_leito' => 'nome do leito',
        ]);

        $locais->salvar($request->user(), $dados);

        return back()->with('success', 'Local salvo com sucesso.');
    }
}
