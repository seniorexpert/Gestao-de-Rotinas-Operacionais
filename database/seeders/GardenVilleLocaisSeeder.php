<?php

namespace Database\Seeders;

use App\Services\CadastroLocais;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use SplFileObject;

class GardenVilleLocaisSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(CadastroLocais $locais): void
    {
        $unidade = DB::table('empresas')->where('empresa', 'Garden Ville')->sole(['id_empresa']);
        $arquivo = new SplFileObject(__DIR__.'/locais_garden_ville.csv');
        $arquivo->setCsvControl(',', '"', '');
        $arquivo->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        $cabecalho = $arquivo->fgetcsv();
        $linhas = [];

        while (($linha = $arquivo->fgetcsv()) !== false) {
            $linhas[] = array_combine($cabecalho, $linha);
        }

        $total = $locais->importar((int) $unidade->id_empresa, $linhas);
        $this->command?->info("$total novo(s) local(is) da Garden Ville cadastrado(s).");
    }
}
